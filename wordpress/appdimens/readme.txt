=== AppDimens ===
Contributors: bodenberg
Tags: responsive, css, spacing, typography, blocks
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 3.3.0
License: Apache-2.0
License URI: https://www.apache.org/licenses/LICENSE-2.0

Responsive sizes for themes and blocks. Write the size once and it follows the screen, with CSS alone.

== Description ==

AppDimens turns one size into the right size on phones, tablets, laptops and TVs. It adds CSS variables to your site and no JavaScript.

* **Blocks:** open Advanced and add a class such as `p:16sdp`, `fs@sw600:18ssp` or `gap@landscape:12sdp`.
* **CSS and theme.json:** write `calc(16 * var(--sdp))`.
* **Twelve strategies** (scaled, percent, power, fluid, auto, diagonal, fill, fit, interpolated, logarithmic, perimeter, density).
* **Your own strategies**, in the JSON document that every AppDimens library reads.

The same names and the same math exist for Android, iOS, Flutter, React Native, the web, .NET and more: https://github.com/bodenberg/appdimens

It collects nothing and calls no outside service.

== Installation ==

1. Upload the zip in Plugins > Add New > Upload Plugin, and activate it.
2. Add a class such as `p:16sdp` to a block, or open Settings > AppDimens.

== Frequently Asked Questions ==

= A new class has no effect in the editor =

The editor reads the classes when it opens. Save and reload to see a new one there. The site shows it at once.

= Does it work with a page cache? =

Yes. The page does not depend on the visitor.

== Changelog ==

= 3.3.0 =
* First version.
