# Auto WebP

Automatically converts newly uploaded JPG and PNG images to WebP and deletes the original JPG/PNG, so the Media Library only keeps the smaller WebP file.

> **Built with AI assistance** for YXETech's own WordPress sites and shared freely **as-is** under GPLv2+. No formal support or warranty is provided, though issues and pull requests are welcome.

- **Repository:** https://github.com/YXETECH/auto-webp
- **Version:** 1.0.0

## Features

- Converts **new** JPG/JPEG and PNG uploads to WebP using WordPress's built-in image editor.
- Deletes the original JPG/PNG after a successful conversion, so only the `.webp` file (and its thumbnails) remain. PNG transparency is kept.
- Leaves files that are already WebP, plus GIF, SVG, animated PNG (APNG) and non-image files, unchanged.
- Does **not** touch images that are already in the Media Library. Only new uploads (and images added by code or imports, such as WP-CLI `media import`) are converted.
- If conversion fails, or the original cannot be deleted, the original JPG/PNG is kept and the upload still succeeds. The reason is written to the PHP error log with the prefix `[Auto WebP]`.
- No external services and no API keys. Everything runs on your own server.
- Emergency kill switch in `wp-config.php` (see below).

## How it works

The plugin runs on WordPress's `wp_handle_upload` and `wp_handle_sideload` filters, right after a file is saved into `wp-content/uploads` and before WordPress creates the attachment and its thumbnail sizes. It saves a `.webp` copy, compares sizes if that option is on, deletes the original, and tells WordPress that the uploaded file is now the `.webp`.

## Requirements

- WordPress 5.8 or later (WebP support in the WordPress image editor was added in 5.8).
- PHP with the GD extension (built with WebP support) or Imagick with WebP support. The settings page shows a warning if the server cannot write WebP, and uploads are then kept as-is.
- PHP 7.0 or later is recommended.

## Installation

1. Download `auto-webp-v1.0.0.zip` from the [Releases](https://github.com/YXETECH/auto-webp/releases) page.
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, choose the zip, click **Install Now**, then **Activate**.

## Settings

Go to **Settings → Media** and scroll to the **Auto WebP** section:

| Setting | Default | What it does |
|---|---|---|
| Enable automatic WebP conversion for new JPG/PNG uploads | On | Turns conversion on or off. |
| WebP quality (1 to 100) | 82 | Higher means better quality but larger files. |
| Keep the original JPG/PNG if the WebP version would be larger | On | If the WebP file is the same size or bigger, the original is kept and the WebP copy is discarded. |

## Emergency kill switch

If uploads misbehave, add this line to `wp-config.php` above the "stop editing" line:

```php
define( 'AUTO_WEBP_DISABLED', true );
```

Uploads then behave exactly as they did without the plugin. You can also deactivate the plugin, or rename the folder `wp-content/plugins/auto-webp`.

## Things to know

- The original JPG/PNG is **deleted** after conversion (unless the "keep if larger" option applies). Keep your own copies of original images if you need them.
- Links or content that point directly to an old `.jpg`/`.png` upload URL will not find that file after it has been converted.
- Some older email clients, apps or services may not display WebP images.

## Uninstall

Deleting the plugin from the **Plugins** screen removes its settings. Images are never deleted.

## Changelog

### 1.0.0
- First public release. Converts new JPG/PNG uploads to WebP and removes the originals, with settings under Settings → Media and a wp-config.php kill switch.
- Prepared for GitHub: author set to YXETech, license details added. No change to how the plugin works.

## License

GPLv2 or later. See [LICENSE](LICENSE).

---
Steve Grok
