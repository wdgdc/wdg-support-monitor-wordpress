# Deployment and Releases

This package ships through two channels, and a release has to cover both:

| Channel | Who uses it | How they get a new version |
| --- | --- | --- |
| Packaged plugin zip | Sites with the plugin in `wp-content/plugins/wdg-support-monitor` | WordPress self-update from `https://plugins.wdg.dev/info.json` |
| Composer package `wdgdc/wdg-wp-support-monitor` | Themes, plugins, and MU-plugin loaders that require it | `composer update`, resolved from git tags |

Both channels are driven by a git tag in the form `vX.Y.Z`. Publishing a GitHub release for that tag triggers the build.

## How the pieces fit

```
GitHub release published (tag vX.Y.Z)
  -> .github/workflows/release-zip.yml
     build job
       1. check-version.sh X.Y.Z                             (fails unless the committed version is X.Y.Z)
       2. fail unless the tagged commit is on master, and php -l every PHP file
       3. rsync repo into build/wdg-support-monitor (drops .git, .github, vendor, *.zip, ...)
       4. composer install --no-dev --optimize-autoloader   (run directly, COMPOSER_ROOT_VERSION=X.Y.Z)
       5. zip as wdg-support-monitor-X.Y.Z.zip               (excludes composer.json, composer.lock, dotfiles)
       6. gh release upload -> attaches the zip to the GitHub release
     deploy job (the only job with the WDG Dev key; runs no third-party actions)
       7. scp -> developer@$WDGDEV_HOST:/var/www/html/plugins/wdg-support-monitor-X.Y.Z.zip
          (through a temp name; fails if that zip is already published)
  -> .github/workflows/update-info-json.yml   (skipped for prereleases)
       1. confirm the zip exists on WDG Dev
       2. read Requires PHP from the tagged wdg-support-monitor.php
       3. rewrite info.json with the new version, download_url and requires_php,
          unless info.json already offers a higher version
       4. upload to /var/www/html/info.json and check the live URL reports X.Y.Z
  -> sites see the update in wp-admin / wp plugin list
```

### Version resolution

The version is committed in two places, and the zip ships them as-is:

- The `Version:` header in `wdg-support-monitor.php`
- `Core::VERSION` in `src/Core.php`

`.github/scripts/check-version.sh` fails when they disagree. The "Version Check" workflow runs it on every pull request and push to `master`, and "Release Zip" runs it with the tag's version, so a release fails unless the tag matches both.

The workflow strips the `v` from the tag with `${GITHUB_REF_NAME/v/}`, which removes the first `v` anywhere in the tag, so stick to `vX.Y.Z` or `X.Y.Z` tag names.

### Self-update on installed sites

`Core::plugin_info()` hooks `update_plugins_plugins.wdg.dev` (matching the `Update URI` header). It fetches `https://plugins.wdg.dev/info.json`, caches the result for 12 hours in the `plugins` object cache group, and hands WordPress the update details. The file can be a single object or an array of objects; for an array, the entry with the highest `version` wins.

Fields read from each entry:

| Field | Required | Notes |
| --- | --- | --- |
| `name`, `slug`, `author`, `author_profile` | yes | `slug` must be `wdg-support-monitor` |
| `version` | yes | Compared with the installed `Version:` header |
| `download_url` | yes | Used for both `url` and `package` |
| `tested` | no | Defaults to `Core::TESTED_WP_VERSION` (`7.1.5`) |
| `requires_php` | no | Defaults to `8.1` |
| `sections.screenshots` | no | |

Example entry:

```json
{
  "name": "WDG Support Monitor",
  "slug": "wdg-support-monitor",
  "author": "WDG - The Web Development Group",
  "author_profile": "https://www.webdevelopmentgroup.com",
  "version": "1.1.3",
  "download_url": "https://plugins.wdg.dev/plugins/wdg-support-monitor-1.1.3.zip"
}
```

Composer and MU-plugin installs do not use this path. They boot through `src/index.php` and never load `wdg-support-monitor.php`. The plugin file starts `Core`, which registers the update check, only when the plugin has `vendor/autoload.php` and no `composer.json`, which is true only for the release zip. A developer checkout with `composer install` is therefore never offered the zip, which would delete it. Without `vendor/` (for example, GitHub's "Source code" archive), the plugin shows an admin notice and does nothing.

Updates are offered only to a copy in the `wdg-support-monitor` folder. WordPress installs the update into that folder and deletes the old one, so a copy in a differently named folder would be left deactivated. Move such a copy to `wdg-support-monitor` and reactivate it.

Inactive copies are never offered updates, because WordPress only loads active plugins.

## Cutting a release

1. **Update the changelog.** Move the entries under `## Unreleased` in `CHANGELOG.md` into a new `## X.Y.Z` heading. Leave an empty `## Unreleased` heading at the top.

2. **Bump the version.** Set `Version: X.Y.Z` in `wdg-support-monitor.php` and `const VERSION = 'X.Y.Z';` in `src/Core.php`. The "Version Check" workflow fails the PR if they differ.

3. **Merge to `master`.** Open a PR from the feature branch, get it reviewed, and merge. Releases are cut from `master`.

4. **Publish the GitHub release.**

   ```bash
   gh release create vX.Y.Z --target master --title "vX.Y.Z" --notes "<changelog entries>"
   ```

   The workflow listens for `release: published`. A draft release does not trigger it until you publish it. Pushing a tag without creating a release does not trigger it at all (though Composer consumers will still see the tag).

5. **Watch the workflow.** `gh run watch` or the Actions tab. When it finishes, the release has a `wdg-support-monitor-X.Y.Z.zip` asset and the same file sits in `/var/www/html/plugins/` on the WDG Dev host.

6. **Confirm `info.json` updated.** The "Update info.json" job runs after the zip upload and points `https://plugins.wdg.dev/info.json` at the new zip. It keeps any other fields already in the file (such as `tested` or `sections`) and changes `version`, `download_url` and `requires_php`. It fails if it cannot read the live file for any reason other than a 404. On a release lower than the version `info.json` already offers (a fix on an older line), it leaves the file unchanged. It is skipped for prereleases; to publish one, or to re-point the file by hand, run the workflow from the Actions tab (or `gh workflow run update-info-json.yml -f version=X.Y.Z`).

   A prerelease that you later promote to a full release runs nothing, so run "Update info.json" by hand with its version.

   Each version's zip is published once. If the deploy job fails after the zip reached WDG Dev, a re-run stops at the existing zip; run "Update info.json" by hand instead.

7. **Verify.**
   - Download the release zip and check that it contains a single `wdg-support-monitor/` folder, a `vendor/` directory, and a `wdg-support-monitor.php` header with the right version.
   - On a site running the plugin, clear the cache (`wp cache flush`, or wait out the 12 hour cache) and run `wp plugin list --name=wdg-support-monitor --fields=name,version,update_version`.
   - After updating a site, run `wp wdg-support-monitor update` and confirm a successful response from the endpoint.

## Configuration the workflow needs

Set these in the GitHub repo settings under Secrets and variables > Actions:

| Name | Kind | Purpose |
| --- | --- | --- |
| `WDGDEV_HOST` | variable | Hostname of the WDG Dev server that hosts plugin zips |
| `WDGDEV_KNOWN_HOSTS` | variable | That server's host keys in `known_hosts` format |
| `WDGDEV_SSH_KEY` | secret | Private key for the `developer` user on that host |
| `GITHUB_TOKEN` | built in | Uploads the zip to the release (job has `contents: write`) |

The workflows write `WDGDEV_KNOWN_HOSTS` to `known_hosts` and fail if it is empty. To fill it, run `ssh-keyscan <host>` and check the fingerprints (`ssh-keygen -lf <file>`) against a known-good copy, such as your own `~/.ssh/known_hosts`. Update it if the server's host keys change.

## Local test builds

To build a zip without publishing a release:

```bash
composer install --no-dev --optimize-autoloader
composer zip-plugin X.Y.Z-test
```

`zip-plugin` zips the working directory using `.zip-exclude`. The argument only names the zip file; the plugin inside reports the committed version. Unlike the CI build, the files sit at the root of the archive instead of inside a `wdg-support-monitor/` folder, so unzip it into `wp-content/plugins/wdg-support-monitor/` by hand rather than uploading it through wp-admin. Run `composer install` again afterward to restore dev dependencies.

Zip files are gitignored.

## Rolling back

WordPress does not downgrade plugins through the update API. To back out a bad release:

1. Re-point `info.json` at the last good version so no more sites pick up the bad one: `gh workflow run update-info-json.yml -f version=<last good version>`.
2. Fix forward: revert the change on `master` and cut a new patch release (for example `1.1.4`).

Sites that already installed the bad release stay on it until the patch release, because WordPress only offers a version higher than the installed one. For a single site that needs the old build right away, install the previous zip from its GitHub release manually (`wp plugin install <zip> --force`).

For Composer consumers, pin the previous tag in the consuming project's `composer.json` until the patch release is out.

## Legacy: `composer release`

`composer release` runs `Scripts::release`, an older manual flow that built the zip and an `info.json` locally. It reads the version from a root `index.php` that no longer exists, so it fails as-is. Use the GitHub release flow above.
