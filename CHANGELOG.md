# Changelog

## Unreleased

- Fix the **View details** link on the Plugins screen, which showed "Plugin not found" because WordPress asked wordpress.org for this plugin. A `plugins_api` filter now serves the popup from the update server's `info.json`, with the plugin description and the bundled changelog. If the update server can't be reached, it uses the local plugin headers.
- Raise the default tested-up-to WordPress version from 6.9.4 to 7.1.5, now set once in `Core::TESTED_WP_VERSION`.
- Expand the plugin description to say what the monitor reports.
- Commit `wdg-support-monitor.php` as a static file instead of generating it at release time. `Core::VERSION` holds the same version, a "Version Check" workflow fails when they differ, and "Release Zip" fails when the tag doesn't match. Removes `.build-plugin.php` and the `build-plugin` Composer script.
- Start the self-update check only when the plugin has `vendor/` and no `composer.json`, which is true only for the release zip, so a Composer-managed copy or a developer checkout is never replaced by a zip update.
- Offer updates only to a copy in the `wdg-support-monitor` folder. WordPress installs updates there and deletes the old folder, which left a copy in any other folder deactivated.
- Show an admin notice when `vendor/autoload.php` is missing, instead of activating silently.
- Ignore `info.json` entries whose `version` or `download_url` is not a non-empty string, and drop non-scalar `tested` and `requires_php` values, so a malformed file cannot break update screens.
- Add a `Requires PHP: 8.1` header to the plugin file. "Update info.json" now copies it into `requires_php`.
- Release workflows pass the tag-derived version and the WDG Dev host to shell commands through environment variables, and write the pinned host keys in the `WDGDEV_KNOWN_HOSTS` variable to `known_hosts` instead of trusting `ssh-keyscan` during the run.
- Upload to WDG Dev from a separate job that holds the deploy key and runs no third-party actions, and run `composer install` directly. The upload refuses to replace a published zip and goes through a temp name.
- Fail releases whose tag is not on `master`, and lint PHP in "Release Zip" and "Version Check".
- "Update info.json" fails on fetch errors other than a 404, never moves `info.json` to a lower version on the release path, and reports an SSH failure separately from a missing zip.

## 1.1.4

- Report installed themes in the addons payload with type `theme`: stylesheet slug, Name header, installed version, the available update from the `update_themes` transient, and `active` for the current theme and its parent. On multisite, any theme in use on a subsite also counts as active.

## 1.1.3

- Add optional `wikit_core_version` reporting when Composer metadata shows `wdgdc/wikit-core` is installed.
- Show `Not configured` for the API endpoint in `wp wdg-support-monitor info` when `WDG_SUPPORT_MONITOR_API_ENDPOINT` isn't set, instead of `null`, which triggered a PHP 8.1+ deprecation notice in WP-CLI's YAML output.

## 1.1.2

- Extract version and self-update logic out of the monitor into a dedicated `Core` class.
- Split zip packaging into its own `zip-plugin` Composer command, separate from `build-plugin`.
- Fix the release zip workflow filename and add a `.zip-exclude` list for local test builds.

## 1.1.1

- Cache remote plugin release metadata before returning update information.
- Add the release zip workflow and related release packaging updates.

## 1.1.0

- Add self-update support backed by `https://plugins.wdg.dev/info.json`.
- Use the package version when building the plugin entry file.
- Generate the root plugin file as part of the release/build flow.

## 1.0.4

- Add `php_version` to the reported extras payload.

## 1.0.3

- Refine the packaging flow for zip builds.
- Use a stable plugin folder name inside release archives.
- Fix the packaged plugin version in the generated entry file.

## 1.0.2

- Add `WDG_SUPPORT_MONITOR_SITE_URL` so the reported site URL can be overridden.
- Remove unneeded filtering as part of the reporting cleanup.

## 1.0.1

- When `WDG_SUPPORT_MONITOR_ALLOW_LOCALHOST` is enabled, treat the configured API endpoint as an external host (via `http_request_host_is_external`), so reports can be sent to a localhost endpoint during testing.
- Clean up the reporting flow and refresh the initial documentation.

## 1.0.0

- Initial release of the WordPress support monitor package.
- Add support payload reporting for WordPress core, installed addons, and update recommendations.
- Add Composer-compatible bootstrapping, WP-CLI commands, request signing, and configuration safeguards for misconfigured installs.
