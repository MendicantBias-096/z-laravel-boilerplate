---
paths:
  - ".mcp.json"
  - "app/Mcp/**"
  - "routes/ai.php"
---

# MCP

- Servers are registered in `routes/ai.php`: `Mcp::local()` for command-line agents,
  `Mcp::web()` for remote clients. The `mcp-development` skill has the rest.
- A tool of this project earns its place when no single file has the answer.
- `.mcp.json` holds only this project's servers. One that needs a token or suits one
  person (Sentry, Context7) goes in that person's own configuration:
  `claude mcp add --scope user`.
