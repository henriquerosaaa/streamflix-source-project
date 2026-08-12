# StreamFlix

Site de streaming estilo Netflix com tema dark/clean e detalhes em verde vibrante (#00e676). Consome a API pública **superflixapi.pro** (filmes, séries, animes, doramas, canais e eventos).

## ✨ Funcionalidades

- **Catálogo**: carrosséis de filmes, séries, animes e doramas via `/lista`
- **Detalhes**: página com capa, sinopse, botão assistir e favoritar
- **Player**: iframe da API com controles customizados (play/pause, tela cheia) e **mini player flutuante** que continua tocando ao rolar a página
- **Canais**: grade de canais ao vivo + programação XMLTV
- **Eventos**: eventos esportivos ao vivo, próximos e resultados
- **Busca global**: `/lista?category=pesquisa&q=...` com resultados agrupados e abas por tipo
- **Usuários (PHP + SQLite)**: cadastro, login com sessão, perfil com histórico e favoritos

## 🛠 Requisitos

- PHP **7.4+** (recomendado 8.x)
- Extensões: `pdo_sqlite`, `curl` (ou `allow_url_fopen`), `json`, `mbstring`, `simplexml` (para grade XMLTV)
- Apache com `mod_rewrite` (ou qualquer servidor com suporte a PHP — o `.htaccess` é opcional)

## 🚀 Instalação

1. **Subir os arquivos** para o diretório público do servidor (ex.: `htdocs`, `www`, `public_html`).

2. **Instalar PHP com as extensões** (Ubuntu/Debian):
   ```bash
   sudo apt install php-cli php-sqlite3 php-curl php-mbstring php-xml
   ```

3. **Permissões de escrita** — os diretórios abaixo precisam ser graváveis pelo usuário do PHP:
   ```bash
   chmod -R 775 database cache logs
   ```
   *(O banco `database/database.sqlite`, o cache e os logs são criados automaticamente na primeira execução.)*

4. **Configurar a API** (opcional): a URL base já vem definida em `config.php` como `https://superflixapi.pro`. Se a API mudar, edite a constante `API_URL`.

5. **Acessar** `http://seusite/` — pronto! O banco SQLite e as tabelas são criados automaticamente.

## 📁 Estrutura

```
├── index.php          → Home com carrosséis
├── detalhes.php       → Detalhes do conteúdo (assistir/favoritar)
├── player.php         → Player + mini player
├── canais.php         → Canais ao vivo + grade XMLTV
├── eventos.php        → Eventos esportivos
├── buscar.php         → Pesquisa global
├── perfil.php         → Histórico e favoritos (requer login)
├── login.php / cadastro.php / logout.php
├── ajax.php           → Endpoints JSON (favoritos, histórico)
├── config.php         → Constantes, sessão e conexão SQLite
├── functions.php      → Consumo da API, cache e helpers
├── .htaccess          → Segurança e URLs amigáveis (opcional)
├── assets/
│   ├── css/style.css
│   ├── js/main.js  |  player.js
│   └── img/favicon.svg
└── includes/
    ├── header.php  |  footer.php
```

## 🔌 Endpoints da API usados

| Recurso | Endpoint |
|---|---|
| Lista | `/lista?category={filme\|serie\|anime\|dorama}&format=json` |
| Gêneros | `/lista?category=filme&type=generos&format=json` |
| Por gênero | `/lista?category=filme&type=tmdb&genero=acao&format=json` |
| Canais | `/lista?category=canais&format=json` |
| Eventos | `/lista?category=eventos&status=live&format=json` |
| Pesquisa | `/lista?category=pesquisa&q=matrix&format=json` |
| Guia XMLTV | `/lista?category=guia` |
| Player filme | `/filme/{id}` |
| Player série | `/serie/{id}/{temporada}/{episodio}` |

**Personalização do player** (hashes):
- `#color:00e676` → cor verde
- `#noEpList` → oculta a lista de episódios

## 🧪 Testes rápidos

- **Testar a API no navegador**:
  ```
  https://superflixapi.pro/lista?category=filme&format=json
  ```
- **Testar o player**: acesse `player.php?id=tt0068646&type=filme`
  (O Poderoso Chefão) ou `player.php?id=1396&type=serie&t=1&e=1` (Breaking Bad).

## ⚠️ Observações

- Todas as requisições à API são feitas **pelo servidor (PHP)** para evitar CORS.
- As respostas da API são **cacheadas por 10 minutos** em `cache/` (`CACHE_TTL` em `config.php`).
- A API não fornece detalhes (elenco/sinopse); a página de detalhes usa o título/capa recuperados da API e exibe um resumo estático.
- Font Awesome e Google Fonts (Inter) são carregados via CDN — é necessário acesso à internet no navegador.



Imagem do site:
![StreamFlix](https://repository-images.githubusercontent.com/1332378677/b7266ddf-4a1a-422c-b8a0-d0efa34efebe)

## 📄 Licença

Uso livre para fins educacionais/pessoais. O conteúdo exibido pertence aos respectivos proprietários; a API é de terceiros e pode mudar sem aviso.
