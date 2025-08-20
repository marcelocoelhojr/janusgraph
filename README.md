## JanusGraph + Laravel (Demo)

Aplicação de exemplo que integra o banco de grafos JanusGraph com Laravel via Gremlin, incluindo uma interface simples de visualização do grafo (Cytoscape) e endpoints REST para manipular vértices e arestas.

### Stack
- **Backend**: Laravel 11 (PHP 8.3)
- **Graph**: JanusGraph 0.6.3 (Gremlin Server)
- **Cliente Gremlin**: `brightzone/gremlin-php`
- **Infra**: Docker Compose (Nginx + PHP-FPM + JanusGraph)
- **UI**: Página simples com Cytoscape em `graph.blade.php`

### Arquitetura (Docker Compose)
- `janusgraph` (porta 8182): servidor Gremlin do JanusGraph
- `app` (PHP-FPM na porta 9000): aplicação Laravel
- `nginx` (porta 8080): servidor HTTP que publica a aplicação

Ao subir os serviços, a aplicação fica acessível em `http://localhost:8080`.

---

## Como rodar

### Requisitos
- Docker e Docker Compose instalados

### Subir tudo com Docker
```bash
docker compose up -d
```

- Aplicação: `http://localhost:8080`
- API base: `http://localhost:8080/api`
- JanusGraph (Gremlin Server): `http://localhost:8182/gremlin` (exposto pelo container)

Para parar:
```bash
docker compose down
```

---

## Endpoints da API
Base: `http://localhost:8080/api`

- `GET /graph/ping` — Verifica conectividade com o Gremlin Server
- `POST /graph/person` — Cria um vértice `person`
  - Body JSON: `{ "name": "Alice" }`
- `GET /graph/person` — Lista nomes de vértices `person`
- `POST /graph/edge` — Cria uma aresta entre duas pessoas
  - Body JSON: `{ "from": "Alice", "to": "Bob", "label": "knows" }` (label opcional)
- `GET /graph` — Retorna o grafo atual normalizado em `{ nodes, edges }`
- `GET /graph/search?name=ali` — Busca pessoas por substring (case-insensitive)
- `GET /graph/neighbors?name=alice&depth=1` — Vizinhos de `alice` (1 a 5 saltos)
- `GET /graph/graphson?q=g.V().valueMap(true)` — Retorna a resposta bruta do Gremlin Server (GraphSON)

### Exemplos (curl)
```bash
# Ping
curl http://localhost:8080/api/graph/ping

# Criar pessoa
curl -X POST http://localhost:8080/api/graph/person \
  -H 'Content-Type: application/json' \
  -d '{"name":"Alice"}'

# Listar pessoas
curl http://localhost:8080/api/graph/person

# Criar aresta (Alice -> Bob)
curl -X POST http://localhost:8080/api/graph/edge \
  -H 'Content-Type: application/json' \
  -d '{"from":"Alice","to":"Bob","label":"knows"}'

# Obter grafo
curl http://localhost:8080/api/graph

# Buscar por substring (ex.: "ali")
curl "http://localhost:8080/api/graph/search?name=ali"

# Vizinhos em 2 saltos a partir de "Alice"
curl "http://localhost:8080/api/graph/neighbors?name=Alice&depth=2"

# GraphSON bruto (consulta customizada)
curl "http://localhost:8080/api/graph/graphson?q=$(python3 - <<'PY'\nimport urllib.parse as u; print(u.quote("g.V().limit(5).valueMap(true)"))\nPY)"
```

---

## Interface de Visualização
- Acesse `http://localhost:8080` para abrir a página com Cytoscape.
- Na barra superior, é possível adicionar pessoas, criar arestas e recarregar a visualização.

---

## Configuração

- URL do Gremlin Server: variável `GREMLIN_SERVER_URL`
  - Definida em `docker-compose.yml` (para o container `app`) como `http://janusgraph:8182/gremlin`
  - Lida em `laravel-app/config/gremlin.php`

Se desejar apontar para outro servidor Gremlin, ajuste `GREMLIN_SERVER_URL` no `docker-compose.yml` e reinicie os serviços.

---

## Estrutura do Projeto (arquivos-chave)
- `docker-compose.yml` — orquestração dos serviços (JanusGraph, app e Nginx)
- `nginx/default.conf` — configuração do Nginx para servir o Laravel via PHP-FPM
- `laravel-app/Dockerfile` — imagem PHP-FPM da aplicação
- `laravel-app/composer.json` — dependências e scripts úteis
- `laravel-app/routes/api.php` — rotas da API do grafo
- `laravel-app/routes/web.php` — rota da UI (`/`)
- `laravel-app/app/Services/GremlinClient.php` — cliente Gremlin (conexão e fallback de GraphSON)
- `laravel-app/app/Http/Controllers/GraphController.php` — endpoints e normalização de GraphSON
- `laravel-app/resources/views/graph.blade.php` — UI com Cytoscape

---

## Desenvolvimento (opcional, fora do Docker)
O fluxo recomendado é via Docker. Se optar por rodar localmente, você precisará de:
- PHP 8.2+ e Composer 2+
- Node.js 18+ (para `vite` se for usar assets)

Comandos úteis (na pasta `laravel-app/`):
```bash
composer install
php artisan key:generate
php artisan serve
# Em paralelo (se necessário):
npm install
npm run dev
```

ATENÇÃO: Fora do Docker, a variável `GREMLIN_SERVER_URL` deve apontar para seu Gremlin Server (por padrão: `http://localhost:8182/gremlin`).

---

## Solução de Problemas
- `GET /api/graph/ping` retornando erro:
  - Verifique se o container `janusgraph` está de pé e acessível na porta 8182
  - Confirme `GREMLIN_SERVER_URL` em `docker-compose.yml`
- Grafo vazio na UI:
  - Tente criar alguns vértices (`/api/graph/person`) e arestas (`/api/graph/edge`) e recarregar

---



