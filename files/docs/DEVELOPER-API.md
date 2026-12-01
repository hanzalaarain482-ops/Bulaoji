# Developer API and MCP server

BulaoJi has one MCP server (Model Context Protocol) that apps and AI assistants (Claude, ChatGPT, Cursor ...) can use
to **read** orders and technicians. It is off until the super admin turns it on.

## For the owner (super admin)
1. Open **Admin > Developers > API directory** (only super admins see it). Turn the big switch **ON**.
2. Share the developer page: `https://YOUR-SITE/developer/`. A developer fills in name, email, company, what they will
   build and a password. You get a notification.
3. In the API directory press **Approve** (or Reject with a reason). Only after approval can the developer create an
   API key on their page (max 3 keys each). The key is shown to them once; the database keeps only a hash.
4. You can **Revoke** any key, **Block** a developer (all their keys stop), turn single tools off, or turn the whole
   API off. Calls per key (24 h) and per tool (7 days) are shown.

Super admin = an admin without a city (when City franchises is installed), otherwise the first admin account.

## For developers
- URL: `https://YOUR-SITE/mcp/` (Streamable HTTP, JSON responses, POST only)
- Header: `Authorization: Bearer bj_xxx` (or `X-API-Key: bj_xxx` if your host strips Authorization)
- Claude Code: `claude mcp add --transport http bulaoji https://YOUR-SITE/mcp/ --header "Authorization: Bearer bj_xxx"`
- Limit: 60 tool calls a minute per key.

| Tool | What it returns |
|---|---|
| `list_orders` | Orders, newest first. Filters: status, date_from, date_to, service_id, technician_id, limit, offset |
| `get_order` | One order: service, prices, timeline, technician, review |
| `order_summary` | Orders per status + value of completed orders for a date range |
| `list_technicians` | Technicians. Filters: status, service_id, city, online, search, limit, offset |
| `get_technician` | One technician: service, city, rating, jobs done, level, last 10 orders |
| `list_services` | Service categories with ids |

Never returned: phone numbers, emails, CNIC, passwords, addresses, live locations, documents. Customers are shown by
first name only.

## Files
- `core/developer-api.php`: tables (created on first use, setting `dev_schema`), keys, switches, tools
- `mcp/index.php` (+ `mcp/.htaccess`): the MCP server
- `developer/index.php`: developer sign-up, login, keys, how to connect
- `admin/api-directory.php`: approvals, keys, on/off switches
