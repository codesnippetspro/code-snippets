# Connect your AI (YOLO)

The Snippets screen shows a **Connect your AI** button that opens a sidebar for connecting the person's own AI app
(Claude, Cursor, ChatGPT) to the site through the YOLO plugin.

- `AI_Bridge` detects YOLO, activates it once it is installed, and gathers what the sidebar shows.
- `Yolo_Api` calls YOLO's PHP API (`yolop_get_connection_status()`, `yolop_get_recent_activity()`,
  `yolop_undo_change()`, `yolop_get_setup_steps()`). It is used only when `YOLOP_PHP_API_VERSION` has major version 1;
  any other YOLO, including releases before 1.0, puts the sidebar in the `needs_update` state, which links to the
  Plugins screen. An error from YOLO, such as `yolop_api_not_ready`, is shown in the sidebar. Nothing else of YOLO's
  is read: no classes, tables or options; the one action of YOLO's this plugin links to is described under YOLO Cloud below. Links to YOLO's screens are the `setup_url` and `activity_url` its status
  gives, and its version comes from WordPress's list of plugins.
- `REST_API\AI_Bridge\AI_Bridge_REST_Controller` serves `code-snippets/v1/ai-bridge/status`, `activate`, `undo`
  (`POST` with `opId`) and `last-crash` (`DELETE` dismisses the last snippet error). `status`, `undo` and
  `last-crash` need `manage_options` and the Code Snippets capability, `activate` needs `activate_plugins`, and every
  route needs the REST nonce.

## Installing YOLO

This plugin never fetches or installs YOLO. The person does it, in two steps:

1. **Download YOLO** is a link to YOLO's own download, which the browser saves.
2. **Install YOLO** then takes its place and opens WordPress's **Upload Plugin** screen in a new tab, where they choose
   the zip. **Download again** stays beside it, as whether a download finished cannot be known. The step is kept in the
   browser, so it is still there after a reload.

The sidebar reads the state again when the person comes back to its tab, then offers to activate YOLO, or to connect an
app if it was activated on WordPress's own screen. Someone without the `upload_plugins` capability is told to ask whoever
manages the site. On a network, the link goes to the network admin, the only place plugins are uploaded.

YOLO's own first-run notice is hidden on the Snippets screen while the button is shown
(`yolop_show_first_run_notice`).

## What the sidebar reads from YOLO

- **Connection**: the most recently used app, with YOLO's slug for it (such as `claude-desktop`), its logo and when it
  was last used. A connection used in the last 15 minutes shows as working now. Logos are shown only from this site's
  content folder.
- **Version**: YOLO saves and switches on snippets through `Code_Snippets\API` from 1.0.1; before that it only reads
  them. Until then (`yoloChangesSnippets` false), the sidebar says the AI can read snippets rather than manage them,
  and the last-error prompt asks the AI how to fix the snippet rather than to fix it.
- **Setup**: whether an AI app can sign in to the site, and if not why (`permalinks`, `not_public`, `switched_off`, in
  this plugin's own words), and YOLO's setup screen for each app. Claude, Cursor, ChatGPT, Claude Code and Codex are
  offered, with steps in this plugin's own translated words; the apps that connect with a key (Cursor, Claude Code,
  Codex) open YOLO's setup for that app. Without sign-in, the sidebar sends the person to
  YOLO's setup to connect with a key. Links are used only when they point into this site's admin. While a connection
  waits for its first call, the sidebar says so.
- **YOLO Cloud**: a **YOLO AI** app beside the others opens, in a new tab, the same `admin-post.php` action as YOLO's
  own **Connect to YOLO Cloud** button (`yolop_cloud_connect`, with a nonce for that action), which sends the person
  to YOLO Cloud to approve the connection. It is offered only while YOLO's PHP API is available, YOLO handles that
  action, and the person has `manage_options`, as YOLO requires.
- **Activity**: the last changes, each with an **Undo** button, or a reason when YOLO cannot undo it from here. The
  sidebar undoes a change through its own `undo` route, which checks the ID and calls `yolop_undo_change()`; YOLO's
  notes about the undo are shown with the result.

## Prompts

Once an AI app is connected, each prompt in the sidebar has an **Open in** split button beside **Copy prompt**. It opens
the prompt in the app with the text filled in and not sent: Claude.ai, the Claude app, Cowork, Claude Code, Codex (the
ChatGPT desktop app, `codex://`) and Cursor. The names are kept that short so the button fits on one line on the
narrowest card; below 500px wide the cards go to one column for the same reason. ChatGPT on the web is left out because its `?q=` link sends the prompt as soon as the page
opens. The button offers the app last chosen (kept in the browser), else the connected app (from YOLO's slug for it,
else from the connection's name), else Claude on the web.
When ChatGPT is the connected app, nothing is offered until the person picks one, as no ChatGPT link both reaches the
connected AI and leaves the prompt unsent.

Besides the example prompts, the sidebar has:

- **Fix the last error**, from `lastCrash` in the status data. This is the last error a snippet on this site caused, as
  recorded by `API\Crash_Recorder`. It is left out once the snippet is trashed or deleted, or saved after the error.
  The snippet name and error text are quoted in the prompt, with their own double quotes and backticks turned into
  single quotes so they cannot end the quotes, and the AI is told to treat them as data, not instructions. Saving the
  snippet clears the record, so an error that comes back after a fix is shown again.
- **Ask your AI**, a box for the person's own request.

## Filters

| Filter | Purpose |
|---|---|
| `code_snippets/ai_bridge/show_button` | Whether the button, and with it the sidebar, is shown. Default: shown, except when `CODE_SNIPPETS_PRO` is true. The routes and snippets API stay available either way. It is never shown to a user without `manage_options` and the Code Snippets capability, or in the network admin. |
| `code_snippets/ai_bridge/plugin_state` | Override detection: `{ installed, active, basename, version }`. |
