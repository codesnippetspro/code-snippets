# Connect your AI (YOLO)

The Snippets screen shows a **Connect your AI** button that opens a sidebar for connecting the person's own AI app
(Claude, Cursor, ChatGPT) to the site through the YOLO plugin.

- `AI_Bridge` detects YOLO, installs and activates it, and gathers what the sidebar shows.
- `Yolo_Release` downloads the current YOLO release from `yolo-plugin.cloud` and verifies it before installing, as
  YOLO's own updater does: the manifest's `download_url` must be YOLO's own address for that version, the zip must
  hash to the manifest's SHA-256, that hash must carry an Ed25519 signature by one of YOLO's pinned release keys, and
  `yolop.php` inside must have the signed version. Both requests send `CodeSnippets/<version>` as their user agent,
  never WordPress's own, which names the site.
- `Yolo_Adapter` reads YOLO's own state (connections, activity, undo) for YOLO releases that do not answer the filters
  below themselves. It runs at priority 5, so a YOLO callback at the default priority replaces it.
- `REST_API\AI_Bridge\AI_Bridge_REST_Controller` serves `code-snippets/v1/ai-bridge/status`, `install`,
  `activate` and `last-crash` (`DELETE` dismisses the last snippet error).

Installing only happens after the person confirms a dialog that says what YOLO is, that it is downloaded from YOLO's
own servers rather than WordPress.org, and how to remove it. YOLO's own first-run notice is hidden on the Snippets
screen while the button is shown (`yolop_show_first_run_notice`).

## Prompts

Once an AI app is connected, each prompt in the sidebar has an **Open in** split button beside **Copy prompt**. It opens
the prompt in the app with the text filled in and not sent: Claude (web, desktop, Cowork, Code), the ChatGPT desktop
app (`codex://`) and Cursor. ChatGPT on the web is left out because its `?q=` link sends the prompt as soon as the page
opens. The button offers the app last chosen (kept in the browser), else the connected app, else Claude on the web.
When ChatGPT is the connected app, nothing is offered until the person picks one, as no ChatGPT link both reaches the
connected AI and leaves the prompt unsent.

Besides the example prompts, the sidebar has:

- **Fix the last error**, from `lastCrash` in the status data. This is the last error a snippet on this site caused, as
  recorded by `API\Crash_Recorder`. It is left out once the snippet is trashed or deleted, or saved after the error.
  The snippet name and error text are quoted in the prompt, with their own double quotes and backticks turned into
  single quotes so they cannot end the quotes, and the AI is told to treat them as data, not instructions. Saving the
  snippet clears the record, so an error that comes back after a fix is shown again.
- **Ask your AI**, a box for the person's own request.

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
| `code_snippets/ai_bridge/show_button` | Whether the button is shown. Default: users with `manage_options`, outside the network admin. It can hide the button, but not show it to anyone else. |
| `code_snippets/ai_bridge/plugin_state` | Override detection: `{ installed, active, basename }`. |
| `code_snippets/ai_bridge/install_package` | Install this HTTPS URL or local zip instead of the verified release; an empty string disables installing. |
