<?php

namespace App\Http\Controllers;

use App\Services\GremlinClient;
use Illuminate\Http\Request;


class GraphController extends Controller
{
    public function __construct(private GremlinClient $gremlin) {}

    public function ping()
    {
        try {
            $data = $this->gremlin->run("g.inject(1)");
            return response()->json([
                "ok" => true,
                "connected" => true,
                "data" => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                "ok" => false,
                "connected" => false,
                "error" => $e->getMessage()
            ], 500);
        }
    }

    public function addPerson(Request $request)
    {
        $validated = $request->validate([
            "name" => "required|string|min:1",
        ]);

        $name = addslashes($validated['name']);
        $query = "g.addV('person').property('name', '$name').property('city', 'Belo Horizonte')";

        $result = $this->gremlin->run($query);

        return response()->json([
            "created" => true,
            "result" => $result
        ]);
    }


    public function listPersons()
    {
        $query = "g.V().hasLabel('person').values('name')";
        $result = $this->gremlin->run($query);
        return response()->json(["persons" => $result]);
    }

    public function addEdge(Request $request)
    {
        $validated = $request->validate([
            "from" => "required|string|min:1",
            "to" => "required|string|min:1",
            "label" => "sometimes|string|min:1",
        ]);

        $label = addslashes($validated["label"] ?? "knows");
        $from = addslashes($validated["from"]);
        $to = addslashes($validated["to"]);

        $query = "
        g.V().has('person','name','$from')
          .as('a')
          .V().has('person','name','$to')
          .addE('$label').from('a')
    ";

        $result = $this->gremlin->run($query);

        return response()->json([
            "created" => true,
            "result" => $result
        ]);
    }

    private function unwrap($value)
    {
        if (is_array($value)) {
            if (isset($value[0]) && $value[0] === 'g:List' && isset($value[1]) && is_array($value[1])) {
                return array_map(fn($v) => $this->unwrap($v), $value[1]);
            }
            if (isset($value['@type'], $value['@value'])) {
                if ($value['@type'] === 'g:List') {
                    return array_map(fn($v) => $this->unwrap($v), $value['@value']);
                }
                if ($value['@type'] === 'g:Map') {
                    $flat = $this->unwrap($value['@value']);
                    $out = [];
                    for ($i = 0; $i + 1 < count($flat); $i += 2) {
                        $k = $this->unwrap($flat[$i]);
                        $v = $this->unwrap($flat[$i + 1]);
                        $out[$k] = $v;
                    }
                    return $out;
                }
                if ($value['@type'] === 'janusgraph:RelationIdentifier' && isset($value['@value']['relationId'])) {
                    return $value['@value']['relationId'];
                }
                return $this->unwrap($value['@value']);
            }

            return array_map(fn($v) => $this->unwrap($v), $value);
        }
        return $value;
    }

    public function graph()
    {
        $nodesQuery = "g.V().project('id','label','name').by(id()).by(label()).by(values('name').fold())";
        $edgesQuery = "g.E().project('id','label','out','in').by(id()).by(label()).by(outV().id()).by(inV().id())";

        $nodesRaw = $this->gremlin->run($nodesQuery);
        $edgesRaw = $this->gremlin->run($edgesQuery);

        $nodesList = $this->unwrap($nodesRaw);
        $edgesList = $this->unwrap($edgesRaw);

        if (isset($nodesList['error'])) {
            $nodesList = [];
        }

        if (isset($edgesList['error'])) {
            $edgesList = [];
        }


        $nodes = array_map(function ($n) {
            if (isset($n['name']) && is_array($n['name'])) {
                $n['name'] = $n['name'][0] ?? null;
            }
            // garante string no id
            if (isset($n['id']) && !is_string($n['id'])) {
                $n['id'] = (string) $n['id'];
            }
            if (!isset($n['label']) && isset($n['name'])) {
                $n['label'] = $n['name'];
            }
            return $n;
        }, is_array($nodesList) ? $nodesList : []);

        $edges = array_map(function ($e) {
            if (isset($e['id']) && !is_string($e['id'])) {
                $e['id'] = (string) $e['id'];
            }
            foreach (['out', 'in'] as $k) {
                if (isset($e[$k]) && !is_string($e[$k])) {
                    $e[$k] = (string) $e[$k];
                }
            }
            return $e;
        }, is_array($edgesList) ? $edgesList : []);

        return response()->json([
            'nodes' => $nodes,
            'edges' => $edges
        ]);
    }

    public function search(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|min:1',
        ]);

        $term = strtolower($validated['name']);

        $query = "g.V().hasLabel('person').project('id','name').by(id()).by(values('name').fold())";
        $raw = $this->gremlin->run($query);
        $list = $this->unwrap($raw);

        $persons = array_values(array_filter(array_map(function ($n) use ($term) {
            if (!is_array($n)) return null;
            $name = $n['name'] ?? null;
            if (is_array($name)) {
                $name = $name[0] ?? null;
            }
            if (!is_string($name)) return null;
            if (stripos($name, $term) === false) return null;
            $id = $n['id'] ?? null;
            if (!is_string($id)) {
                $id = is_scalar($id) ? (string) $id : null;
            }
            return ['id' => $id, 'name' => $name];
        }, is_array($list) ? $list : [])));

        return response()->json(['persons' => $persons]);
    }

    public function neighbors(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|min:1',
            'depth' => 'sometimes|integer|min:1|max:5',
        ]);

        $name = addslashes($validated['name']);
        $depth = (int)($validated['depth'] ?? 1);

        if ($depth < 1) {
            $depth = 1;
        }
        if ($depth > 5) {
            $depth = 5;
        }

        if ($depth === 1) {
            $query = "g.V().has('person','name','$name').both().dedup().project('id','label','name').by(id()).by(label()).by(values('name').fold())";
        } else {
            $query = "g.V().has('person','name','$name').repeat(both()).times($depth).dedup().project('id','label','name').by(id()).by(label()).by(values('name').fold())";
        }

        $raw = $this->gremlin->run($query);
        $list = $this->unwrap($raw);

        $nodes = array_values(array_filter(array_map(function ($n) use ($name) {
            if (!is_array($n)) return null;
            if (isset($n['name']) && is_array($n['name'])) {
                $n['name'] = $n['name'][0] ?? null;
            }
            if (isset($n['id']) && !is_string($n['id'])) {
                $n['id'] = (string) $n['id'];
            }
            if (!isset($n['label']) && isset($n['name'])) {
                $n['label'] = $n['name'];
            }

            if (isset($n['name']) && is_string($n['name']) && $n['name'] === $name) {
                return null;
            }
            return $n;
        }, is_array($list) ? $list : [])));

        return response()->json([
            'neighbors' => $nodes,
            'depth' => $depth,
        ]);
    }

    public function graphson(Request $request)
    {
        $validated = $request->validate([
            'q' => 'sometimes|string|min:1',
        ]);

        $query = $validated['q'] ?? 'g.V().project("vertex", "edges")
  .by(valueMap(true))
  .by(bothE().elementMap().fold())
';

        try {
            $result = $this->gremlin->run($query);
            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'error' => true,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
