# Connect your AI (YOLO)

The Snippets screen shows a **Connect your AI** button that opens a sidebar for connecting the person's own AI app
(Claude, Cursor, ChatGPT) to the site through the YOLO plugin.

- `AI_Bridge` detects YOLO, installs and activates it, and gathers what the sidebar shows.
- `Yolo_Release` downloads the current YOLO release from `cloud.yolo.rocks` and verifies it before installing: the
  zip must hash to the SHA-256 in YOLO's release manifest, and that hash must carry an Ed25519 signature by one of
  YOLO's pinned release keys (the same check YOLO's own updater makes).
- `Yolo_Adapter` reads YOLO's own state (connections, activity, undo) for YOLO releases that do not answer the filters
  below themselves. It runs at priority 5, so a YOLO callback at the default priority replaces it.
- `REST_API\AI_Bridge\AI_Bridge_REST_Controller` serves `code-snippets/v1/ai-bridge/status`, `install` and
  `activate`.

Installing only happens after the person confirms a dialog that says what YOLO is, that it is downloaded from YOLO's
own servers rather than WordPress.org, and how to remove it.

## Filters YOLO can implement

| Filter | Value |
|---|---|
| `code_snippets/ai_bridge/status` | `{ connected: bool, agent_label: string }`: whether an AI app has made an authenticated call. |
| `code_snippets/ai_bridge/agents` | List of `{ label, last_seen (Unix time), live? }`, most recent first. |
| `code_snippets/ai_bridge/mcp_url` | The MCP address an AI app connects to. |
| `code_snippets/ai_bridge/activity` | List of `{ summary, area, agent, time (Unix time) }`, newest first. Second argument: the limit. `area` is one of `snippets`, `code`, `settings`, `content`, `plugins`, `other`. |
| `code_snippets/ai_bridge/undo` | `{ available: bool, url: string }`: an admin URL on this site that undoes the last change and redirects with `undone=1`, `undone=0` or `undone=conflict&msg=…`. |

## Other filters

| Filter | Purpose |
|---|---|
| `code_snippets/ai_bridge/show_button` | Whether the button is shown. Default: users with `manage_options`, outside the network admin. |
| `code_snippets/ai_bridge/plugin_state` | Override detection: `{ installed, active, basename }`. |
| `code_snippets/ai_bridge/install_package` | Install this HTTPS URL or local zip instead of the verified release; an empty string disables installing. |
