# Error Pages

Version 1.0.2 · Zen Cart 1.5.8 through 3.0.0 · PHP 7.4 through 8.5 · GPL v2 · by myZenCartZone.com (dbltoe)

Gives your store its own "page not found" (404) and "temporarily unavailable" (503) pages. Each is a simple hanging-sign page that carries your logo and your colors, and each is a plain file in the store folder, so it still shows when PHP or the database is down.

## What your visitors see

**The 404 page** is shown for an address that doesn't exist. It has:

- your logo, linked to the home page
- a sign reading 404 and a short line of your choosing
- your own opening statement
- a short list of likely reasons
- the address they asked for
- a box that searches your store, already filled with the words from the address
- a box that searches your site with Google
- a **Return To Home Page** button
- a **Report This Error** button

**The 503 page** is shown when the server can't answer: the hosting account is at its limit, PHP has failed, or the database can't be reached. It has your logo, the sign, your message, an optional contact line and a **Try Again** button. It has no menu and no search, because nothing behind them would work while the store is down.

Neither page loads anything from another site. There are no outside scripts, fonts or icon kits, so the pages appear at once and can't be broken by someone else's outage.

## Installing

1. Copy the `zc_plugins/ErrorPages` folder into your store's `zc_plugins` folder.
2. In your admin, open **Modules > Plugin Manager**, select **Error Pages** and press **Install**.
3. Open **Tools > Error Pages**.

Once it's installed, a superuser can open this guide from the **ReadMe** button in Plugin Manager.

The pages are written the first time anyone views a storefront page after the install. The Error Pages screen asks for one itself whenever you save, so you don't have to wait for a visitor.

## Does my server need setting up?

On cPanel hosting, no. cPanel servers already show a file named `404.shtml` or `503.shtml` from the store folder when those errors happen.

The Status section checks this for you each time you open the screen: it asks your store for an address that doesn't exist and looks at the answer. If your server isn't showing the new page, the screen shows the two lines to add to the `.htaccess` file in the store folder:

```
ErrorDocument 404 /404.shtml
ErrorDocument 503 /503.shtml
```

If your store is in a subfolder, the screen shows the lines with that folder in them.

## Settings

Everything is under **Tools > Error Pages**.

| Setting | What it does |
| --- | --- |
| Error Pages | The master switch. Off takes the generated files away and puts back any file that was there before them. |
| 404 Page | Writes `404.shtml`. |
| Take Over Zen Cart's Own 404s | An unknown `main_page` shows the same 404 page, at the address the visitor asked for, with a real 404 status. Off hands those requests back to Zen Cart, which redirects them to the home page or to its own page. |
| 503 Page | Writes `503.shtml`. |
| Database-Down Page | Also writes the 503 page to `nddbc.html`, the file Zen Cart shows when it can't reach the database. |
| On The Sign | The short line under the number. Up to 40 characters; a long line is squeezed to fit. |
| Opening Statement | The first thing the visitor reads. |
| Likely Reasons | One per line. Leave it empty to show none. |
| Store Search, Google Search | Each search box has its own switch. |
| Report This Error Button | See "Reports" below. |
| Send Reports To | Leave empty to use the store owner's address. |
| Message, Contact Line | The 503 page's wording. The contact line is optional, for example a phone number. |
| Logo | Leave empty to use the logo your store's header shows. To use another image, give its path from the store folder or a full https address. |
| Colors | Seven colors: page background, page text, sign face, sign frame, sign lettering, button and button text. |

The wording is plain text. Anything that looks like HTML is removed when you save.

### Colors

**Match My Store's Colors** reads the colors your home page is actually drawn with (background, text, header, links and buttons) and fills in the seven boxes. It changes nothing until you press **Save Settings**. Where a pair it finds would be hard to read, it uses black or white instead.

The **Readability Check** under the color boxes shows the contrast of each pair as you change it. A contrast of 7 or more is easy to read for nearly everyone.

**Use The Default Colors** puts the seven boxes back to the colors the plugin came with.

## Reports

**Report This Error** sends you the missing address and the page the visitor came from, which is usually the page holding the bad link. The visitor types nothing and sees a short thank-you page.

- Each reported address is listed at the bottom of Tools > Error Pages, with a count of how many times it was reported.
- You get one email the first time an address is reported, and never more than 10 emails an hour.
- Only addresses on your own site are accepted, and the list stops growing at 2,000 addresses until you remove some.
- No visitor details are kept: no name, no email address, no IP address.

## How the pages stay up to date

Each storefront page view compares a fingerprint of your settings, your store's name and your template with the one saved at the last build. That is a very small check. Only when something has changed are the three files written again. So a new setting, a renamed store or a new logo reaches the pages on the next page view, with no scheduled task.

### Where the logo comes from

The plugin doesn't guess at a file name. When it rebuilds, it reads back the page your store just sent and uses the logo image it finds in the header. So it follows whatever your template does: a `.png`, `.jpg`, `.webp` or `.svg`, a renamed file, a logo typed straight into the header template, or a template with its own logo setting.

- Change the header template to show a different logo and the pages follow on the next page view.
- Replace the image but keep its file name and the pages already point at it. Nothing needs rebuilding.
- If your header shows no logo image (a text-only or background-image logo), the pages use the logo named in your language file, and failing that your store's name. The **Logo** setting overrides all of it.

**Rebuild Pages** on the Error Pages screen writes them again whenever you want.

## Files it writes, and files that were already there

The plugin writes up to three files in the store folder: `404.shtml`, `503.shtml` and `nddbc.html`.

If one of those is already there and the plugin didn't write it, the plugin keeps it beside the new one with `.errpg-original` added to its name, for example `nddbc.html.errpg-original`. Switching the page off, or uninstalling, deletes the plugin's file and puts the original back under its own name.

`nddbc.html` comes with Zen Cart. A Zen Cart upgrade puts Zen Cart's copy back; press **Rebuild Pages** afterward and the plugin replaces it again.

No other file in your store is changed, and no template file is touched.

## Uninstalling

**Modules > Plugin Manager > Error Pages > Un-Install** removes the three files (putting back any originals), the settings, the list of reports and the Tools menu entry.

## Good to know

- The pages are in one language: the wording you type in the settings.
- The 404 page's search boxes and its report button work without JavaScript. Showing the address asked for, and filling the search boxes from it, need JavaScript.
- A missing product or category still gets Zen Cart's own "not found" message inside your store's pages. The plugin doesn't change those.
- If your admin is on a different address than your storefront, Match My Store's Colors and the missing-address check can't read the storefront; set the colors by hand.

## Support

Error Pages is written and maintained by myZenCartZone.com (dbltoe). Questions and reports are welcome in the Zen Cart forum support thread (https://www.zen-cart.com/threads/207496?page=1#post-1348037), which is also linked from the plugin's panel in Plugin Manager. The source is on GitHub (https://github.com/dbltoe/Error_Pages).

## Donations

This plugin is free. If it has saved you time or money, a donation is always welcome.

- Donate to JEANDRET, who maintains this plugin: https://myzencartzone.com/index.php?main_page=page&id=215
- Donate to Zen Cart, the free, open-source software this plugin runs on: https://www.zen-cart.com/donate

## Changelog

See `changelog.txt`. Version 1.0.2 adds Zen Cart 2.0.2, 2.1.1 and 2.2.3 to the supported versions; nothing in how the plugin works changed.

## License

Error Pages is free software under the GNU General Public License, version 2 (https://www.gnu.org/licenses/old-licenses/gpl-2.0.html); the full text is in `LICENSE`. Copyright © 2026 myZenCartZone.com (dbltoe).
