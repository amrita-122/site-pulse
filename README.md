# Site Pulse

A WordPress plugin that watches the things a maintenance provider gets asked about: WordPress and PHP versions, pending updates, debug mode and HTTPS.

- **Dashboard widget** with the current state and anything that needs attention
- **Settings page** (Settings > Site Pulse) for alerts, check frequency and thresholds
- **Scheduled checks** with a history of past results
- **Email alerts** when a new issue appears, and once more when everything is fixed
- **REST API**, so one central tool can poll many client sites
- **WP-CLI commands** for use over SSH

Requires WordPress 6.5 and PHP 7.4.

## Screenshots

**Dashboard widget**, on a local site, where debug mode and missing HTTPS are expected and not reported as issues:

<img src="docs/dashboard-widget.png" alt="Site Pulse dashboard widget showing an All good badge above a table of WordPress, PHP, update, debug and HTTPS details" width="486">

**Settings and history:**

<img src="docs/settings-page.png" alt="Site Pulse settings page with alert, frequency and threshold options, and a history table of past checks" width="800">

## Run it locally

You need Docker and `npm install -g @wordpress/env`.

```bash
wp-env start
```

Open http://localhost:8888/wp-admin (user `admin`, password `password`). `wp-env stop` shuts it down.

> **Don't delete the plugin from the local Plugins screen or run `wp plugin uninstall`.** This folder is mounted into WordPress, so that deletes your source code. Deactivating is safe.

## REST API

| Route | Returns |
| --- | --- |
| `GET /wp-json/site-pulse/v1/status` | The current report |
| `GET /wp-json/site-pulse/v1/history?per_page=10` | Past reports, newest first (up to 100) |

To connect a central tool:

1. On the client site, add a user with the role **Site Pulse Monitor**. It can read these two routes and nothing else. Avoid using an administrator: an Application Password can do everything its user can.
2. As an administrator, edit that user and add an Application Password.
3. Call the API with it:

```bash
curl --user "monitor:xxxx xxxx xxxx xxxx xxxx xxxx" https://client.example/wp-json/site-pulse/v1/status
```

`status` is `ok`, `warning` or `critical`. Each issue has a `code` that stays the same between versions, so match on that and not on `message`.

## WP-CLI

```bash
wp site-pulse status                 # current state
wp site-pulse status --format=json
wp site-pulse check                  # refresh update data, save to history, send any alert
```

Locally, put `wp-env run cli` in front.

## Extending it

Add a field to every report:

```php
add_filter( 'site_pulse_snapshot', function ( array $snapshot ) {
	$snapshot['theme'] = wp_get_theme()->get( 'Name' );
	return $snapshot; // Filters must return the value.
} );
```

Add a check of your own:

```php
add_filter( 'site_pulse_issues', function ( array $issues, array $snapshot ) {
	if ( $snapshot['active_plugins'] > 40 ) {
		$issues[] = array(
			'code'     => 'too_many_plugins',
			'severity' => 'warning',
			'message'  => 'More than 40 plugins are active.',
		);
	}
	return $issues;
}, 10, 2 );
```

## How the code is organized

| File | Job | WordPress concepts |
| --- | --- | --- |
| `site-pulse.php` | Loads and connects everything | Plugin header, `plugins_loaded` |
| `includes/class-site-pulse-status.php` | Gathers facts | Filters, site transients |
| `includes/class-site-pulse-checks.php` | Decides what is an issue | Filters |
| `includes/class-site-pulse-monitor.php` | Runs checks, sends alerts | WP-Cron, `wp_mail` |
| `includes/class-site-pulse-history.php` | Stores past reports | Custom post types, `WP_Query`, post meta |
| `includes/class-site-pulse-settings.php` | Reads and cleans options | Options, Settings API, sanitizing |
| `includes/class-site-pulse-admin.php` | Settings page and "Check now" | Nonces, capabilities, enqueueing CSS |
| `includes/class-site-pulse-dashboard.php` | Dashboard widget | Actions, escaping |
| `includes/class-site-pulse-access.php` | Read-only role | Roles and capabilities |
| `includes/class-site-pulse-rest.php` | REST routes | `register_rest_route`, permission callbacks |
| `includes/class-site-pulse-cli.php` | Terminal commands | WP-CLI |
| `uninstall.php` | Removes all stored data | Uninstall |

## Good to know

- WP-Cron runs when someone visits the site. On a quiet site, checks can be late unless a real cron job calls `wp-cron.php`.
- Alerts use `wp_mail`, which many hosts deliver poorly without an SMTP plugin.
- Debug mode and missing HTTPS are not reported when the environment type is `local` or `development`.

## Tests and linting

```bash
wp-env run cli wp eval-file wp-content/plugins/site-pulse/tests/run.php
wp-env run cli --env-cwd=wp-content/plugins/site-pulse composer install
wp-env run cli --env-cwd=wp-content/plugins/site-pulse composer lint
```

The tests run in a database transaction that is rolled back, so they don't touch your local settings.
