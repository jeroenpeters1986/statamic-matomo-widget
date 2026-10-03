
## How to install?

Install via the Control Panel or via composer

```bash
composer require jeroenpeters1986/statamic-matomo-widget
```

## Add environment variables
Add the following to your `.env` file:

```dotenv
MATOMO_URL=https://your-matomo-url
MATOMO_SITE_ID=1
MATOMO_API_TOKEN=your-token-auth
```

## Enable Widget

Add widget to control panel configuration `config/statamic/cp.php` file.

e.g:
```php
[
	'type' => 'matomo',
	'width' => 50,
],
```

## Compatibility
This widget is compatible with Statamic v3.3 until v6. There is no constraint
on the Statamic version upon install, so you can install it on any Statamic v3.3+ version,
also for future versions. If you encounter any issues, please create an issue on GitHub.
