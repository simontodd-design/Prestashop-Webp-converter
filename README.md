# PrestaShop WebP Converter

A simple tool for converting your PrestaShop product images to WebP format and configuring automatic browser-based delivery.

## What It Does

- Converts JPG and PNG product images to WebP format
- Keeps your original images intact (WebP files sit alongside them)
- Configures your .htaccess to serve WebP to browsers that support it
- Falls back to the original image for older browsers
- Full revert capability if you change your mind

## Why WebP?

WebP images are typically 25-35% smaller than JPEGs at equivalent quality. For a store with thousands of product images, that adds up to faster page loads and less bandwidth.

## Requirements

- PrestaShop 1.7.x or 8.x
- PHP with GD library (WebP support enabled)
- Apache with mod_rewrite

## Usage

1. Upload `webp_converter.php` to your PrestaShop root directory
2. Change the default password on line 69
3. Access via browser: `https://yoursite.com/webp_converter.php`
4. Scan your images
5. Run a dry-run first to preview what will happen
6. Convert your images
7. Add the .htaccess rules
8. Delete the tool when you're done

## How the .htaccess Rules Work

The tool creates a `.htaccess` file inside your `/img/p/` folder (not your main .htaccess). This is important because PrestaShop's URL rewriting in the main .htaccess happens before our WebP rules would be processed.

By placing the rules in `/img/p/`, they're applied when Apache actually goes to serve the image file. The rules check if the browser supports WebP (via the Accept header). If it does, and a WebP version of the requested file exists, the server sends the WebP file instead.

Your image URLs stay exactly the same. The swap happens transparently at the server level.

## Reverting

If you need to undo everything:

1. Use the "Remove WebP" section to delete all generated WebP files
2. Remove or restore your .htaccess rules
3. Your site goes back to serving the original images

## Important

- **Back up your files** before running any conversion
- **Your main .htaccess is not modified** — WebP rules go in `/img/p/.htaccess`
- **Delete this tool** after use — don't leave it on a production server
- Use the dry-run feature to preview before making changes

## Licence

MIT — do whatever you like with it.

## Contact

- Website: [simontodd.dev](https://simontodd.dev)
- Email: hello@simontodd.dev
