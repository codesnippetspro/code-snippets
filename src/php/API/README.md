# Snippets API for other plugins

Functions another plugin can rely on to manage this site's snippets, such as YOLO saving the code an AI writes.
Their names, arguments, results and errors are a contract, versioned by `CODE_SNIPPETS_API_VERSION`.

```php
if ( defined( 'CODE_SNIPPETS_API_VERSION' ) && version_compare( CODE_SNIPPETS_API_VERSION, '1.0', '>=' ) ) {
	$snippet = \Code_Snippets\API\save_snippet( [ 'name' => 'Hide the admin bar', 'code' => '…' ] );
}
```

## Rules every function follows

- It checks the Code Snippets capability itself (`manage_options` unless a site changes it) and refuses anyone else.
- It returns a `WP_Error` on any failure, with a message that can be shown to the site owner and an HTTP status in its
  data (`[ 'status' => 409 ]`).
- It changes only this site's own snippets. `list_snippets()` can also list the network's snippets, for people who
  manage network snippets; nothing changes them.
- A locked snippet can be read but not changed. A snippet in the trash can be read and restored, but not changed.
- Saving never runs code. A new snippet is saved switched off, and a PHP snippet's code is checked when it is switched
  on. Switching on does not run the code in that request: it runs from the next page load.

## Functions

| Function | Result |
|---|---|
| `get_snippet( int $id )` | The snippet. |
| `list_snippets( array $args = [] )` | `{ total, snippets[] }`: how many snippets match, and a page of them. |
| `save_snippet( array $fields )` | The saved snippet. Leave out `id` to create one. |
| `activate_snippet( int $id )` | The snippet, switched on. |
| `deactivate_snippet( int $id )` | The snippet, switched off. |
| `trash_snippet( int $id )` | `true`. |
| `restore_snippet( int $id )` | The snippet, out of the trash and switched off. |
| `get_last_crash()` | The last error a site snippet caused, or `null`. |
| `clear_last_crash()` | `true`. |

All are in the `Code_Snippets\API` namespace. Switching a snippet on or off when it already is, or restoring one that
is not in the trash, changes nothing and returns it as it is.

A snippet is `{ id, name, description, code, tags[], scope, condition_id, type, priority, active, locked, trashed,
network, shared_network, modified }`:

- `type` is one of `php`, `html`, `css` or `js`.
- `condition_id` is the ID of the `condition` snippet that decides where this snippet runs, or `0` when it has none. A
  `condition` snippet is never active.
- `shared_network` is true for a network snippet shared with every site on the network, and always false for a site's
  own snippets.
- `modified` is in ISO 8601 UTC.

`list_snippets()` lists snippets oldest first. It accepts only:

| Argument | Default | |
|---|---|---|
| `status` | `all` | `all`, `active` or `inactive`. |
| `scope` | all scopes | A scope, or a list of them. |
| `network` | `false` | List the network's snippets instead of this site's. Only on a WordPress network, for people who manage network snippets. |
| `include_trashed` | `false` | Include snippets in the trash. |
| `include_code` | `false` | Include each snippet's `code`; without it, listed snippets have no `code` field. |
| `limit` | `100` | Most snippets to return, from 1 to 500. |
| `offset` | `0` | How many matching snippets to skip. |

`total` counts every snippet that matches, not only this page.

`save_snippet()` accepts only `id`, `name`, `description`, `code` (PHP without an opening `<?php` tag), `tags` (a list,
or comma-separated), `scope` and `priority`. A new snippet needs a `name`, and its scope defaults to `global`. The code
or scope of a snippet that is switched on cannot be changed: switch it off, save, and switch it on again, so the new
code is checked before it runs. CSS and JavaScript scopes need Code Snippets Pro.

## Errors

| Code | Status | When |
|---|---|---|
| `code_snippets_api_forbidden` | 403 | The current user cannot manage snippets, or listing network snippets without managing them. |
| `code_snippets_api_not_found` | 404 | No such snippet, or it is in the trash (except for `get_snippet()` and `restore_snippet()`). |
| `code_snippets_api_invalid` | 400 | A field that cannot be saved, a new snippet without a name, a scope that does not exist, or a list argument that is not known or out of range. |
| `code_snippets_api_needs_pro` | 403 | A CSS or JavaScript scope without Code Snippets Pro. |
| `code_snippets_api_locked` | 409 | The snippet is locked. |
| `code_snippets_api_active` | 409 | Changing the code or scope of a snippet that is switched on. |
| `code_snippets_api_code_error` | 400 | The PHP code has a syntax error, or declares something that already exists, so the snippet stayed off. |
| `code_snippets_api_failed` | 500 | The database refused the change. |

## Changes to this contract

Functions and fields may be added without changing `CODE_SNIPPETS_API_VERSION`. What the existing functions do will
not change without raising it, including how `save_snippet()` tidies the code it stores and when the last crash is
recorded or cleared.

## Finding the snippet that broke the site

`get_last_crash()` gives `{ snippet_id, message, line, fatal, time }`:

- `fatal` is true when the error stopped the page loading, false when it only stopped the snippet's own code.
- `snippet_id` is the snippet whose code was running. It is `null` when a snippet caused the error but it is not known
  which: an error in a hook the snippet added, after its own code ran, can only be traced when snippets run from files.
- An error known to come from a network-wide snippet is not recorded.
- `message` is the first line of PHP's message, without the stack trace or server paths.
- The same error is written at most once an hour.

To check a snippet: call `clear_last_crash()`, switch the snippet on, load the site, then read `get_last_crash()`. An
administrator in WordPress's recovery mode is redirected before the error can be recorded.
