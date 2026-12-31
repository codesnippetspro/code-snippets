=== Code Snippets ===
Contributors: bungeshea, ver3, lightbulbman, 0aksmith, johnpixle, ramiy, carolinaop, andreamorgadova, tallblokeuk
Donate link: https://codesnippets.pro
Tags: code, snippets, php, functions, multisite
License: GPL-2.0-or-later
License URI: license.txt
Stable tag: 4.2.1
Requires at least: 5.5
Tested up to: 7.2
Requires PHP: 7.4

Add custom code to WordPress without editing theme files. Manage PHP and HTML snippets, choose where PHP runs and reuse content with shortcodes.

== Description ==

**Code Snippets** is a free code snippet manager for WordPress with **2 million+ active installations**. Add custom PHP and reusable HTML from your dashboard, switch individual snippets on or off and keep your code when you change themes.

Need the same delivery notice on ten pages? Create one HTML snippet and add its shortcode to each page. Edit the notice once to update all ten.

= Watch Code Snippets 4.2.1 in action =

See how to connect Claude or ChatGPT to WordPress with the optional YOLO plugin and try five Pro demos in the new **Power up** panel.

https://www.youtube.com/watch?v=1ljCNPmzepM

= What can you do with Power up? =

In the free plugin, administrators can open **Power up** at the top right of the Snippets screen.

* **Try five Code Snippets Pro demos.** Round the corners of a button with CSS or choose who sees a sale banner with Conditions. Try JavaScript, generate a sample snippet with Blueprints or see how the AI Agent plans a change. The demos run inside the panel without changing your site.
* **Connect your own AI.** With the free [YOLO](https://yolo.rocks/) plugin, connect Claude, ChatGPT or Cursor to WordPress. Start with a suggested prompt, ask about the last PHP error a snippet caused or write your own request. Review recent changes and use **Undo** where available.
* **Preview another language.** See the Snippets screen in Spanish, French or German without changing your code or site language. You can also install the free [TranslateWP](https://wordpress.org/plugins/translate/) plugin directly from the panel.

YOLO and TranslateWP are separate, optional plugins. You don't need either to create or run snippets.

= Manage PHP and HTML snippets for free =

* **Custom PHP.** Add functions and WordPress hooks without editing theme files. Run code everywhere, only in the admin area or only on the front end. You can also confirm a one-time task and run it once.
* **Reusable HTML.** Insert content into posts and pages with shortcodes. To run embedded PHP, enable **Evaluate PHP code** for that snippet.
* **Code editor.** Write and check code with syntax highlighting and adjustable editor settings.
* **Redesigned toolbar.** Filter your snippets and Community Cloud results by type, then preview code without opening the editor.
* **Snippet library.** Search your code, add descriptions and tags, switch between table and card views, and lock important snippets to help prevent accidental changes.
* **Stats.** See what's active and break down your library by snippet type, run location and tags.
* **Import and export.** Move snippets between sites with JSON files or download the PHP code for use outside the plugin.
* **Multisite.** Manage network-wide snippets alongside those for individual sites.
* **File-based execution.** Optionally run supported snippets from generated files.
* **Safe Mode.** Pause snippet execution while you troubleshoot.
* **Feedback reporter.** Enable it in settings to send a bug report or feature request from your dashboard.

Only run code you trust. Review PHP before activating it and keep a current backup. [Safe Mode](https://codesnippets.pro/doc/safe-mode/) helps with recovery but cannot prevent every error.

= Community-powered Code Snippets Cloud =

Search [Code Snippets Cloud](https://codesnippets.cloud/) from your dashboard, preview code shared by the community and download snippet types supported by your edition. You don't need a Cloud account to create and run local PHP and HTML snippets.

= Code Snippets Pro =

[Code Snippets Pro](https://codesnippets.pro/pricing/) gives you the full tools shown in the demos, plus more ways to manage and review your code.

* **AI Agent.** Describe what you need, refine the plan and approve code generation. Review the resulting snippets before activation. The AI Agent requires a connected Code Snippets Cloud account.
* **CSS and JavaScript snippets.** Add custom styles and interactive behaviour to your site.
* **Gutenberg and Elementor.** Insert snippet content using a block or widget.
* **Conditions.** Use visual rules to choose where and when snippets run.
* **Blueprints.** Fill in a form to generate PHP for custom post types, taxonomies, shortcodes and more.
* **Revision history.** Compare changes and restore a saved version of a snippet.
* **Role permissions.** Choose who can view, create, edit and delete snippets.
* **Diagnostics.** See which snippets ran on the current page. Turn on performance tracking to measure PHP execution time. The separate security scanner flags potentially risky code. Its warnings are advisory, not a security audit.
* **Personal Cloud library.** Synchronise snippets across connected sites and see when local and Cloud copies differ. The personal library requires a connected account and the appropriate licence.

[Compare Free and Pro](https://codesnippets.pro/pricing/)

= For plugin developers =

The Snippets API lets other plugins list, read, save, activate, deactivate, trash and restore snippets. It uses the same permission checks as the Snippets screen. Plugins can also read the last recorded snippet error and, when available, the ID of the snippet that caused it.

= How the optional plugins work =

**YOLO.** Connect your AI with YOLO 1.0 or later. To let your AI save or activate snippets, you need YOLO 1.0.1 or later. YOLO is not hosted on WordPress.org. The plugin and its updates come from [yolo-plugin.cloud](https://yolo-plugin.cloud/download/yolo). Review the documentation and terms for [YOLO](https://yolo.rocks/) before installing it.

Select **Download YOLO** to save the ZIP in your browser. Upload it yourself under **Plugins > Add New > Upload Plugin**, then install and activate it. Code Snippets does not download or install YOLO for you.

Code Snippets reads connection status and recent changes directly from YOLO on your site, without contacting YOLO’s servers for that information. For supported apps, opening a prompt passes its text to the app for review. For ChatGPT, select **Copy prompt** and paste it into your chat. Review the prompt before sending it.

**TranslateWP.** The language preview runs in your browser. It saves nothing and sends nothing for translation. If you have permission to install and activate plugins, select **One click install** to have WordPress download and activate [TranslateWP](https://wordpress.org/plugins/translate/) from WordPress.org. Learn more at [translatewp.ai](https://translatewp.ai/).

= Documentation and community =

* [Documentation](https://codesnippets.pro/docs/)
* [WordPress.org support forum](https://wordpress.org/support/plugin/code-snippets/)
* [Facebook community](https://www.facebook.com/groups/codesnippetsplugin/)
* [Source code and feature requests](https://github.com/codesnippetspro/code-snippets)

= Share your experience =

Find Code Snippets useful? [Leave a review on WordPress.org](https://wordpress.org/support/plugin/code-snippets/reviews/) to share your experience and help others decide whether the plugin suits their needs.

= Translation Credits =

Thank you to everyone who helps make Code Snippets available in different languages. See the [translation contributors](https://github.com/codesnippetspro/code-snippets/blob/core/CREDITS.md#translators) or [contribute a translation](https://translate.wordpress.org/projects/wp-plugins/code-snippets/).

== Installation ==

= Automatic Installation =

1. Open **Plugins > Add New** and search for **Code Snippets**.
2. Click **Install Now**, then **Activate**.
3. Open the **Snippets** menu to add or manage your code.

= Manual Installation =

1. Download and unzip the plugin.
2. Upload the `code-snippets` directory to `wp-content/plugins/`.
3. Activate **Code Snippets** from the **Plugins** screen.

= Multisite Installation =

Network activate the plugin to manage network-wide snippets from Network Admin. Individual sites can also have their own snippets. Network snippets must be activated or shared with the appropriate settings; simply creating a network snippet does not make it run everywhere.

== Frequently Asked Questions ==

= How do I add custom PHP to WordPress without editing functions.php? =

Go to **Snippets > Add New**, name your PHP snippet and paste in code you trust. Choose where it should run. After reviewing and testing the code, click **Save and Activate**. You can turn it off later from the Snippets screen without editing your theme.

= Can I insert PHP into a WordPress post or page? =

Yes. In an HTML snippet, put trusted PHP code inside PHP tags. Enable **Evaluate PHP code** for that snippet, then save and activate it. Paste its shortcode into a Shortcode block wherever you want the output to appear.

= Do I need Pro to connect Claude, ChatGPT or Cursor? =

No. In the free plugin, open **Power up > Connect your AI** and follow the steps to install YOLO and connect your own AI app. This is separate from the built-in Code Snippets Pro AI Agent.

= Will trying a Pro demo change my site? =

No. The five demos run inside the Power up panel. For example, you can test who would see a sale banner without displaying it to visitors. You need Pro to use the full tools on your site.

= Can I turn off the Power up button animation? =

Yes. Open **Power up** and switch off **Button animation** at the bottom of the panel. You can still open the panel whenever you need it.

= How can I recover my site if a snippet causes an error? =

Use Code Snippets Safe Mode to prevent snippet execution while you investigate the problem. Follow the [Safe Mode instructions](https://codesnippets.pro/doc/safe-mode/) for the appropriate recovery method, then fix or deactivate the affected snippet.

= Will I lose my snippets if I change theme or update WordPress? =

Snippets are stored separately from your theme in the WordPress database, so changing theme or updating WordPress does not remove them. Code that depends on a particular theme or plugin may still need updating when that dependency changes.

= Can the plugin be completely uninstalled? =

Enable **Complete Uninstall** under **Snippets > Settings > Advanced** before deleting the plugin through WordPress's Plugins screen if you want stored snippets and plugin settings removed. Export snippets you want to keep first. Leave Complete Uninstall disabled if you want to retain your snippet data when deleting the plugin.

= Can I copy snippets to another site? =

Yes. Choose **Export** for one or more snippets. Import the resulting JSON file on the other site through **Snippets > Import**.

= How do I download a PHP snippet for use without Code Snippets? =

Select the PHP snippet on the Snippets screen, choose **Download** from the bulk actions and click **Apply**. Review the PHP file before using it in a theme or plugin. To move snippets to another site running Code Snippets, use **Export** instead.

= Can I run snippets across a multisite network? =

Yes. Network activation provides a network-level Snippets screen. Activate a network snippet to run it across the network, subject to its execution scope. Individual sites can also have separate snippets, and shared network snippets can be enabled per site where configured.

= Where are snippets stored in the database? =

Local snippets use the site's table prefix followed by `snippets`, for example `wp_snippets` on a single site or `wp_2_snippets` on a subsite. Network snippets use the network's base prefix followed by `ms_snippets`, for example `wp_ms_snippets`. Your actual prefix may differ.

When optional file-based execution is enabled, the plugin also creates files used to execute snippets. Continue managing those snippets through the plugin.

= Where can I get help or request a feature? =

Use the [documentation](https://codesnippets.pro/docs/) or [WordPress.org support forum](https://wordpress.org/support/plugin/code-snippets/) for help. Report bugs and suggest improvements on [GitHub](https://github.com/codesnippetspro/code-snippets/issues), or discuss ideas in the [Facebook community](https://www.facebook.com/groups/codesnippetsplugin/).

= How can I contribute? =

Code Snippets is developed on [GitHub](https://github.com/codesnippetspro/code-snippets). Bug reports, pull requests and [translations](https://translate.wordpress.org/projects/wp-plugins/code-snippets/) are welcome.

= How do I report a security issue? =

Report suspected security vulnerabilities privately through the [Patchstack Vulnerability Disclosure Program](https://patchstack.com/database/vdp/code-snippets). Do not disclose vulnerability details in a public GitHub issue or support topic.

= Can I add HTML, CSS and JavaScript snippets? =

The free plugin supports PHP snippets and HTML content snippets. Dedicated CSS and JavaScript snippet types, plus the additional Gutenberg and Elementor integrations, are available in Pro.

= Do I need a Cloud account? =

No account is required to create and run local PHP and HTML snippets. Community Cloud provides access to shared snippets from within the plugin. Personal Cloud library, synchronisation and connected Pro workflows require an account and the relevant Pro access.

= Will I need to recreate my existing snippets after updating? =

No. Updating the plugin does not require you to recreate your stored snippets. Back up your site and test your custom code when updating WordPress, your theme or other plugins. Compatibility still depends on the code you use and its dependencies.

= Can I switch to an earlier plugin version? =

Users with permission to update plugins can open **Snippets > Settings > Advanced** and use **Switch Version** to choose an available version. Use **Refresh Versions** if the list needs updating. Back up your site and export important snippets before switching versions.

== Screenshots ==

1. Managing local snippets in table view.
2. Creating a PHP snippet in the code editor.
3. Browsing local snippets in card view.
4. Stats overview with snippet totals and breakdowns.
5. Browsing Community Cloud snippets, with Pro-only items clearly marked.
6. Importing snippet export files with duplicate-handling options.

== Upgrade Notice ==

= 4.2.1 =
Adds a Power up panel for connecting Claude, Cursor or ChatGPT to your site through the free YOLO plugin, a redesigned toolbar, and functions for other plugins to manage snippets.

= 4.2.0 =
Security release. Snippet code shown with the source shortcode or block is now hidden until you turn on "Show this code publicly" for that snippet. Check any notices in the Dashboard.

= 4.1.1 =
Restores welcome banners with a new promotional banner design, fixes file-based execution, settings caching and changelog date issues, and improves validation on the Import screen.

= 4.1.0 =
Adds universal search; fixes snippet list caching, the search method menu, sharing network snippets with subsites, slow remote requests delaying admin screens, and safe mode.

= 4.0.0 =
Adds the Stats overview and fixes saving feedback, description display, Elementor compatibility and translation notices. Back up your site before updating.

== Changelog ==

= 4.2.1 (2026-12-30) =

__Added__

* A Power up button at the top right of the Snippets screen for administrators, opening a panel with Code Snippets Pro,
  Connect your AI and TranslateWP. Its animation can be turned off.
* Try Code Snippets Pro features from the Power up panel: AI Agent, CSS, JavaScript, Conditions and Blueprints each
  have a demo that runs in the panel without changing the site.
* Connect your AI: connect Claude, Cursor or ChatGPT to the site through the free YOLO plugin, with steps for
  downloading, installing and connecting it. Connecting requires YOLO 1.0 or later. Saving or activating snippets
  through YOLO requires version 1.0.1 or later.
* Open a prompt in a supported AI app or copy it into your chat. Ask about the last recorded snippet error
  or write your own request.
* Review recent changes made through YOLO and undo individual changes where available.
* A preview of the Snippets screen in Spanish, French or German, and one-click install of the free TranslateWP plugin
  from WordPress.org.
* Functions for other plugins to list, view, save, activate, deactivate, trash and restore snippets, with the same
  permission checks as the Snippets screen.
* Other plugins can read the last recorded snippet error and the ID of the snippet responsible, when known.

__Changed__

* Redesigned the toolbar at the top of the plugin's screens.
* Snippets and Community Cloud results can be filtered by type from a menu.
* The select all checkbox above the snippets list is shown only in card view.

__Fixed__

* Fixed search, bulk actions and pagination above the snippets list staying enabled when there was nothing to use them on.
* Fixed Snippets not staying highlighted in the toolbar when adding or editing a snippet.

= 4.2.0 (2026-12-07) =

__Security__

* Security hardening for how snippet code is shown on the site, for permission checks and for imports. Thanks to Michele
  Cerreta (Pizero) and dxlerYT for responsibly disclosing these issues.

__Added__

* What's new, Changelog and Resources tabs on the Welcome screen.
* A Security Scan section in the snippet editor that introduces the Pro scanner.

__Changed__

* Snippet code shown with the source shortcode or block now needs "Show this code publicly" turned on for that snippet.
* "Evaluate PHP code" and "Evaluate additional shortcode tags" are now settings of each content snippet instead of
  shortcode attributes. The update sets them from each snippet's code, and a notice lists the snippets to check.
* More consistent buttons, notices, tooltips and tables across the plugin's screens.
* Tested up to WordPress 7.2, with better compatibility with the WordPress.org Plugin Check tool.

__Fixed__

* Fixed Save and Activate and Save and Deactivate in Safari, and pressing Enter in the title field deactivating an
  active snippet.
* Fixed error checking in the code editor: valid CSS such as `fr` units and `var()` is no longer flagged, and CSS is
  checked again on WordPress 7.1 and later.
* Fixed the snippet preview: code overlapping the line numbers, and PHP line numbers not matching the editor.
* Fixed Complete Uninstall removing shared data while the other edition is still installed, failing when both are
  deleted together, and leaving network options behind.
* Fixed multisite: bulk actions on a subsite reaching a network snippet with the same ID, and a snippets table upgrade
  or the network table not being completed.
* Fixed the Snippets screen failing to load with damaged welcome data, and the list of plugins to migrate from failing
  to load on WordPress before 6.8.
* Fixed content shortcodes on one page showing different copies of a snippet with file-based execution.
* Fixed the size of the cloud search form, and its search button staying enabled with an empty query.

= 4.1.1 (2026-11-25) =

__Changed__

* Promotional banners now appear in a full-width bar above the plugin header, with a countdown to the end of the offer.
* Promotional banner text is now limited to links and basic formatting.

__Fixed__

* Fixed welcome and announcement banners no longer appearing on the plugin's admin screens, and dismissing a banner
  only hiding it until the next page load.
* Fixed admin pages failing to load when a release date in the changelog could not be read.
* Fixed snippets that were deactivated or deleted while file-based execution was turned off running again once it was
  turned back on, as the file index is now rebuilt from the active snippets.
* Fixed an `Undefined array key "condition_id"` warning on sites with a file index written by an earlier version.
* Fixed snippets no longer running with file-based execution after the site's security keys and salts change.
* Fixed saved settings not being read back correctly on sites with a persistent object cache.
* Fixed warnings on the Welcome screen when its content feed lists fewer than four articles or partners.
* Fixed the plugin failing to uninstall when Complete uninstall is enabled.
* Improved validation of the importer selected on the Import screen. Thanks to crow (via Wordfence) for responsibly
  disclosing this issue.

= 4.1.0 (2026-11-05) =

__Added__

* Universal search in the plugin header, for finding snippets and their code, settings, stats, the welcome screen,
  documentation and Community Cloud snippets from one field, with keyboard navigation and a full results page.
* Labels in the version switcher marking the current, latest, beta and release candidate builds, and the WordPress
  version each was tested up to.

__Changed__

* The version switch warning now notes that beta and release candidate builds are not recommended for production sites.
* Resetting caches now fetches the list of available plugin versions again, and reports how many were found or why none
  could be listed.

__Fixed__

* Fixed the snippets list showing an out-of-date state on sites with a page cache, as the plugin's REST API responses
  were being cached.
* Fixed the Search with AI option missing from the Community Cloud search method menu. (PRO)
* Fixed the share with subsites setting not being applied when a network snippet was saved on multisite.
* Fixed a PHP deprecation notice and a missing browser tab title on the Edit Snippet screen.
* Fixed a long unbroken line of code widening the snippet editor page and pushing the sidebar out of view.
* Fixed admin screens waiting on remote requests for as long as the site's default timeout allows when the Code
  Snippets service or WordPress.org is slow or unreachable: these requests now give up after 5 seconds, or 3 seconds
  for the welcome content.
* Fixed version switch messages being hidden by the admin notice filter, and showing markup from the response as HTML.
* Fixed the version list refresh reporting success when the versions could not be fetched.
* Fixed safe mode failing on sites running a plugin that builds URLs while WordPress is identifying the current user,
  and breaking REST API URLs. Safe mode is now carried on admin links only.
* Fixed the snippet import routes allowing a subsite administrator on multisite to import network snippets without the
  network capability. Thanks to Artus KG for responsibly disclosing this issue.
* Fixed the snippet source shortcodes revealing snippet code in posts written by users who cannot manage snippets.
  Thanks to Het Kalariya for responsibly disclosing this issue.

= 4.0.0 (2026-10-12) =

__Added__

* Stats page for viewing snippet totals and various snippet breakdowns.
* AI Agent for building snippets from a description: it proposes a plan you can refine or approve before any code is
  written, and can revise the snippets it created. (PRO)
* Snippet revisions, with a history of past versions, a side-by-side diff against the current code, and one-click
  restore. (PRO)
* Display conditions for controlling where and when a snippet runs, without writing the checks by hand. (PRO)
* Per-role snippet permissions, so you can decide which roles may view, edit, activate, or delete snippets. (PRO)
* Blueprints for setting up a site from a saved collection of snippets and settings. (PRO)
* Flat file storage, for keeping snippets as files so they can be version-controlled alongside the rest of a site. (PRO)
* "Ran on this page" tracking, showing which snippets actually executed on the page you are viewing. (PRO)
* Natural-language search in Community Cloud, so you can describe what you need instead of guessing keywords. (PRO)
* Snippet deployment from Code Snippets Cloud to connected sites, including deploying several snippets under one shared
  display condition. (PRO)
* Installing a cloud bundle onto a connected site as a standalone plugin. (PRO)
* Updating Code Snippets Pro on a connected site from the cloud dashboard. (PRO)
* Drift detection, which reports when a snippet on the site no longer matches the copy stored in the cloud. (PRO)
* New admin interface for managing snippets, with a cleaner layout, faster interactions, and a more consistent
  experience across plugin screens. (PRO)
* Card view for browsing snippets, with a view switcher on the snippets table and Community Cloud. (PRO)
* Snippet preview modal for viewing snippet code from the snippets table without opening the editor. (PRO)
* Automatic hiding of unrelated admin notices from other plugins on Code Snippets screens. (PRO)
* Admin bar snippet drawer, based on the Deckerweb Snippets workflow, for quick access to snippets and Safe Mode from
  the WordPress admin bar. (PRO)
* Snippet locking to help prevent accidental edits or deletion of important snippets. Props
  to https://github.com/mgiannopoulos24. (PRO)
* Improved screen options on the main snippets table, including controls for visible columns and truncating long snippet
  names or descriptions. (PRO)
* Bulk actions and bulk code download support in the redesigned snippets table. (PRO)
* Featured snippets and improved browsing in Community Cloud. (PRO)
* WordPress modern theme admin styling compatibility. (PRO)
* Clearer accessibility labels, headings, tab markup, table checkboxes, sort buttons, copy buttons, and drag-and-drop
  upload controls. (PRO)
* Feedback reporter for sending bug reports, feature requests and general feedback from the plugin screens, with an
  optional summary of the site environment so the team can reproduce the problem. (PRO)

__Changed__

* Redesigned the main snippets table with improved search, filtering, sorting, pagination, row actions, and bulk
  selection. (PRO)
* Improved the snippet import and migration experience, including clearer file upload handling and third-party plugin
  migration flows. (PRO)
* Improved snippet error handling so activation failures, validation errors, and stack traces are easier to understand.
  (PRO)
* Improved Community Cloud search and filtering, including server-side filters, better result loading, and clearer empty
  states. (PRO)
* Updated the welcome screen, toolbar, import screen, and cloud screens to match the new admin experience. (PRO)
* Updated internal plugin architecture to a cleaner PSR-4 structure for better long-term maintainability. (PRO)
* Improved accessibility across the snippets table, import screen, migration flow, Community Cloud, welcome screen,
  toolbar, dialogs, tooltips, and code editor. (PRO)
* Improved colour contrast and reduced-motion support across admin screens. (PRO)
* Faster loading of large code vaults, which are now fetched a page at a time instead of all at once. (PRO)

__Fixed__

* Fixed AI conversations from one connected site being visible from another. (PRO)
* Fixed a snippet list stored in Code Snippets Cloud being emptied when the site was temporarily unable to read its own
  snippets. (PRO)
* Fixed REST API server error responses on missing snippets. (PRO)
* Fixed redundant frontend logic, improving overall performance. (PRO)
* Fixed Community Cloud search results and pagination to respect WordPress screen options. (PRO)
* Fixed snippet saving and activation feedback to improve validation and runtime error display. (PRO)
* Fixed downloaded Community Cloud snippets appearing as not downloaded after a page reload. (PRO)
* Fixed network snippet lookups using the wrong database table on multisite. (PRO)
* Fixed the inactive snippets count including trashed snippets. (PRO)
* Fixed featured Community Cloud snippets failing to load with some cloud API responses. (PRO)
* Fixed bulk actions in Community Cloud running against an empty selection, so selected snippets were never downloaded.
  (PRO)
* Fixed a fatal error in the Elementor editor on Elementor versions older than 3.19.
* Fixed snippet descriptions staying truncated after the "Truncate long snippet names and descriptions" screen option
  was switched off.
* Fixed saving, activating or deactivating a snippet reporting its previous state, which could leave a deactivated
  snippet running under file-based execution.
* Fixed the snippet editor reporting a save as failed and undelivered when no response was received, which it cannot
  determine.
* Fixed translations being loaded too early, with a notice from WordPress, when posts were queried while plugins were
  still loading.

= 3.10.2 (2026-09-01) =

__Added__

* Added a confirmation flow for run-once snippet execution and hardened the handler to prevent failed or confusing actions.

__Changed__

* Snippet names now respect the row truncation Screen Option in the admin list for better readability.
* Version switching AJAX requests now validate the correct nonce, improving reliability when updating snippet versions.

__Fixed__

* Fixed safe mode fatal errors caused by an undefined wp_get_current_user() call.
* Fixed PHP validation being triggered incorrectly when activating snippets in bulk.
* Fixed saving issues after a user session expires.
* Fixed warnings caused by aliased field names when reading modified snippet fields.
* Fixed vendor autoloader issues by stripping unprefixed namespace references.
* Resolved issues where snippet names and version switches could behave inconsistently in the admin UI.

= 3.10.1 (2026-08-28) =

__Changed__

* Enhanced active-link visibility in the toolbar with border-based styling.

__Fixed__

* Fixed a fatal error affecting snippets that use a `namespace` or `declare` statement.
* Fixed the snippets page rendering blank when another plugin's screen settings filter returned an invalid value.
* Fixed snippet saving on hosts that block REST API `PUT` and `PATCH` requests, by sending writes as `POST` with a method override.
* Fixed the Snippets List Order setting not being applied to the snippets list.
* Fixed admin bar snippet scripts failing to load on the free version, including on the site front end.
* Fixed snippet modified dates being sent without the correct UTC offset.
* Fixed the row truncation screen option not persisting across sessions.
* Fixed inconsistent sidebar label sizes.
* Fixed the sticky editor sidebar showing an unwanted horizontal scrollbar.

= 3.10.0 (2026-08-24) =

__Added__

* New admin interface for managing snippets, with a cleaner layout, faster interactions, and a more consistent experience across plugin screens.
* Card view for browsing snippets, with a view switcher on the snippets table and Community Cloud.
* Snippet preview modal for viewing snippet code from the snippets table without opening the editor.
* Automatic hiding of unrelated admin notices from other plugins on Code Snippets screens.
* Admin bar snippet drawer, based on the Deckerweb Snippets workflow, for quick access to snippets and Safe Mode from the WordPress admin bar.
* Snippet locking to help prevent accidental edits or deletion of important snippets. Props to https://github.com/mgiannopoulos24.
* Improved screen options on the main snippets table, including controls for visible columns and truncating long snippet names or descriptions.
* Bulk actions and bulk code download support in the redesigned snippets table.
* Featured snippets and improved browsing in Community Cloud.
* WordPress modern theme admin styling compatibility.
* Clearer accessibility labels, headings, tab markup, table checkboxes, sort buttons, copy buttons, and drag-and-drop upload controls.

__Changed__

* Redesigned the main snippets table with improved search, filtering, sorting, pagination, row actions, and bulk selection.
* Improved the snippet import and migration experience, including clearer file upload handling and third-party plugin migration flows.
* Improved snippet error handling so activation failures, validation errors, and stack traces are easier to understand.
* Improved Community Cloud search and filtering, including server-side filters, better result loading, and clearer empty states.
* Updated the welcome screen, toolbar, import screen, and cloud screens to match the new admin experience.
* Updated internal plugin architecture to a cleaner PSR-4 structure for better long-term maintainability.
* Improved accessibility across the snippets table, import screen, migration flow, Community Cloud, welcome screen, toolbar, dialogs, tooltips, and code editor.
* Improved colour contrast and reduced-motion support across admin screens.

__Fixed__

* Fixed REST API server error responses on missing snippets.
* Fixed redundant frontend logic, improving overall performance.
* Fixed Community Cloud search results and pagination to respect WordPress screen options.
* Fixed snippet saving and activation feedback to improve validation and runtime error display.
* Fixed downloaded Community Cloud snippets appearing as not downloaded after a page reload.
* Fixed network snippet lookups using the wrong database table on multisite.
* Fixed the inactive snippets count including trashed snippets.
* Fixed featured Community Cloud snippets failing to load with some cloud API responses.

= 3.9.6 (2026-04-28) =

__Fixed__

* Improved permissions handling with snippets REST API.
* Site admin cannot toggle shared network snippets status.

= 3.9.5 (2026-02-05) =

__Fixed__

* Improved security when handling actions for downloading and updating cloud snippets.

= 3.9.4 (2026-01-14) =

__Added__

* New import functionality to migrate snippets from file uploads with drag-and-drop interface.
* Support for importing snippets from other popular plugins (Header Footer Code Manager, Insert Headers and Footers, Insert PHP Code Snippet).
* Enhanced file based execution support with improved multisite mode compatibility.

__Fixed__

* Fixed multisite capability checks in Plugin class.
* Fixed snippet execution logic for multisite support by centralizing trashed snippet handling.
* Fixed multisite snippet handling to ensure local snippets use correct table and filter out trashed snippets.

= 3.9.3 (2025-12-03) =

__Added__

* End-to-end tests to verify the toggle visual state in the snippets list page, improving UI verification and test reliability.

__Fixed__

* Restored missing styles styling and direction-aware layout from Manage menu.
* Ensure correct transformation value is used when detecting state of activation toggle.

= 3.9.2 (2025-11-17) =

__Changed__

* Introduced a custom scissors icon and updated button title for the TinyMCE extension.
* Improved back-navigation styling on the edit page.
* Refined layout for column names and action buttons in the Cloud Snippets list.
* Enhanced overall styling of cloud-related UI components.
* Optimized cloud search with more efficient pagination and snippet retrieval.
* Introduced groundwork to prevent Composer dependency collisions with other plugins.

__Fixed__

* Improved sanitization and normalization across Cloud API and pagination outputs.
* Resolved various TinyMCE issues reported in the WordPress support forum.

= 3.9.1 (2025-11-14) =

__Changed__

* Migrated to native CSS direction handling (RTL/LTR) for improved compatibility and simpler styling
* Updated dependencies to the latest compatible versions

__Fixed__

* Fixed TinyMCE menu button registration to prevent initialization failure
* Fixed the position of the 'code direction' control in the editor

= 3.9.0 (2025-11-13) =

__Added__

* Added contextual notices in the Snippets list table to surface action results and warnings in the UI
* Expanded Multisite Sharing settings for clearer control over network-wide snippet sharing

__Changed__

* Modernized browser support targets and polished admin UI (clearer row-action badges, improved Pro badge hover, refined active snippet name styling)

__Fixed__

* Fixed REST API pagination to return correct results and page counts
* Resolved styling selector so the active snippet name highlights reliably

= 3.8.2 (2025-10-31) =

__Fixed__

* Improved namespaced PHP snippet handling with file based execution.

= 3.8.1 (2025-10-28) =

__Added__

* Code line explanation widget with apply and remove actions for AI-generated comments. (PRO)

__Changed__

* Improved pagination handling and display structure for cloud search results. (PRO)
* Enhanced styling for codevault rows and inactive tabs in cloud interface. (PRO)

__Removed__

* Removed `guzzlehttp/guzzle` dependency to reduce package conflicts. (PRO)

__Fixed__

* Improved file-based snippet handling for multisite installations.

= 3.8.0 (2025-10-24) =

__Added__

* @CarolinaOP and @louiswol94 join the team as plugin contributors.
* File-based execution mode for snippets (Optional in Plugin Settings).
* Version switch option, to help easily rollback the plugin to an earlier release.
* Minor UI improvements to the editor and sidebar.

__Changed__

* Prefixed Composer packages to reduce collisions with other plugins.
* Snippets REST API now supports pagination via page and per_page query parameters.
* Improved editor preview behavior.

__Fixed__

* Fixed issues with snippet evaluation and front-end initialization in edge cases.
* Improved reliability of snippet evaluation.
* JavaScript and CSS snippets loading twice due to a conditions bug. (PRO)
* Fixed issue where some conditions didn’t work due to loading before the loop. (PRO)

= 3.7.0 (2025-08-29) =

__Added__

* New 'conditions' feature: control where and when snippets execute with a powerful logic builder. (PRO)

__Changed__

* Redesigned edit menu with refreshed look and functionality.
* Updated snippet type badges to be more visually distinct.
* Redesigned tooltips used throughout the plugin.
* Moved content snippet shortcode options into separate modal window.
* Updated snippet tag editor to use built-in WordPress tag editor.
* Created proper form for sharing beta feedback.
* Improved UX of snippet activation toggle.

__Fixed__

* Fetching active snippets on a multisite network now respects the 'priority' field above all else when ordering snippets.
* Cloud search appears correctly and allows downloading snippets in the free version of Code Snippets.
* Improved performance of loading admin menu icon.

= 3.6.9 (2025-02-17) =

__Changed__

* Updated `Cloud_API::get_bundles()` to properly check bundle data and return an empty array if no valid bundles are present.
* Refactored `Cloud_List_Table::fetch_snippets()` to always return a valid `Cloud_Snippets` instance.
* Cleaned up bundle iteration code and improved translation handling in the bundles view.

__Fixed__

* Fixed errors in bundle iteration by adding a check for the bundles array before iterating.

**[The full changelog is available on GitHub](https://github.com/codesnippetspro/code-snippets/blob/core/CHANGELOG.md)**
