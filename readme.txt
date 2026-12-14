=== Insight Flex Layout Section ===
Contributors: basbuis
Tags: gutenberg, layout, flexbox, grid, section
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.4.47
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free Gutenberg section block for nestable flex and grid layouts, full-width backgrounds, content width, and hide per device.

== Description ==

Insight Flex Layout Section is a free Gutenberg block for one nestable page section. Choose Flow, Flex row, Flex column, or Grid, and use a different layout on tablet and mobile. The outer section can run full width while the inner content keeps its own width.

This is the free plugin. It is a complete layout block on its own. **Do not activate Insight Flex Layout Section Pro at the same time.** Pro replaces this plugin; the two register the same block.

The block name stays `bb/layout-div`. Layouts saved with Flexible Layout Section keep parsing.

= What you can build =

* Nestable sections
* Align wide / full — background on the outer wrapper, content width on the inner area
* Layout types: Flow, Flex row, Flex column, Grid, including a different type on tablet and mobile
* Quick layout presets (row splits and stacked sections) when a section is still empty
* Gap between direct children, and Remove horizontal padding
* Child width per device, stack on mobile, order on mobile, reverse order
* Equal height (Stretch) and Push last to bottom
* Inner content width: theme, wide, custom (desktop, tablet, and mobile), or full
* Compensate root padding, plus site-wide width, spacing, and breakpoint settings
* Core spacing, colors, borders, and a Media Library background
* Minimum height on desktop, tablet, and mobile
* Inner section settings — apply background, border, or radius to the deepest nested sections in one step
* Hide a section on desktop, tablet, or mobile
* Overlay link with a fixed URL

= Content distribution =

Content distribution is only on an inner section, a section placed inside another section. A top-level section does not show this control.

It sets how that section places its child blocks in the free space: Start, Center, End, or Between. Start keeps the children at the beginning. Center groups them in the middle. End puts them at the far end. Between puts the first child at the beginning and the last child at the far end, with the free space between them.

Flow and Flex column place children from top to bottom. Flex row and Grid place them from left to right.

If you do not choose a value, the section stays as it was. No placement is added.

The section’s placement wins for that direction. Content distribution is justify-content on the section. A child block’s Align setting, when it sets align-self, only moves that one block on the other axis: sideways in Flow and Flex column, or up and down in a Flex row. It does not cancel Start, Center, End, or Between. justify-self on a child does nothing in Flow, Flex row, or Flex column. In Grid it only moves that block inside its own cell. The section still places the row of cells.

== If you need more ==

Insight Flex Layout Section Pro is a separate plugin that replaces this one. It adds:
* Conditional display by taxonomy
* Conditional display by logged-in status
* Conditional display by custom field value
* Dynamic background image from a URL, attachment ID, or custom field
* Dynamic background image inner sections from a URL, attachment ID, or custom field
* Dynamic overlay with a manual url
* Dynamic overlay with post meta field (containing a url)
* Dynamic overlay with presets (home, site url, current post url, author archive, post meta field)
* Sticky position
* Special settings override for deepest nested sections

== Installation ==

1. Upload the `insight-flex-layout-section` folder to `/wp-content/plugins/`, or install the zip via **Plugins → Add New → Upload**.
2. Activate **Insight Flex Layout Section**. Leave **Insight Flex Layout Section Pro** inactive.
3. Edit a post or page and insert **Insight Flex Layout Section** from the **WPInsight** category.

No build step is required.

== Frequently Asked Questions ==

= Can I run this together with Insight Flex Layout Section Pro? =

No. Pro replaces the free plugin. Both register the block `bb/layout-div`. Activate only one.

= Will my existing sections still work? =

Yes. The block name, attributes, and CSS classes that saved content uses are unchanged. This free plugin draws the layout, spacing, hide-on-device rules, fixed overlay links, custom widths, and minimum height on desktop, tablet, and mobile. It does not evaluate conditional display, dynamic backgrounds, dynamic overlay URLs, or sticky position. Those stay in Pro.

= Where are breakpoints configured? =

**Settings → Insight Flex Layout Section → Settings** — tablet and mobile breakpoint values (defaults: 782px and 480px). The Settings tab is for administrators. The Guide tab is available to anyone who can edit posts.

= What does Compensate root padding do? =

The toggle is for a full-width section. Leave the desktop, tablet, and mobile padding fields empty to keep the theme’s side space. A number in those fields replaces that space.

**Settings → Insight Flex Layout Section → Settings.** The same explanation is on the Guide tab.

= When do I turn on Respect theme wrapper? =

Only for themes that do not use WordPress root padding, such as Kadence in FSE mode. Paste one wrapper in Theme wrapper. Kadence: .entry-content-wrap. Astra: .ast-container. GeneratePress: .inside-article. Blocksy: .ct-container. Leave that toggle off on a normal FSE theme. Compensate root padding on the full-width section must also be on. Leave the desktop, tablet, and mobile padding fields empty to keep the theme’s side space. A number in those fields replaces that space.

**Settings → Insight Flex Layout Section → Settings.** The same explanation is on the Guide tab.

= Can I hide a section on mobile? =

Yes. Each section can be hidden on desktop, tablet, or mobile. Breakpoints are under Settings → Insight Flex Layout Section → Settings. The defaults are 782px and 480px.

== Screenshots ==

1. Example section Flow layout
2. Example section Flex column layout
3. Example section Flex row layout
4. Example section Grid layout
5. Example block Style settings
6. Inner section selector helper
7. Advanced extra features [pro]

== Changelog ==

= 2.4.47 =
* Tested up to WordPress 7.2.

= 2.4.46 =
* The Insight Flex Layout Section block shows after a fresh install. The WPInsight category is registered before the block, and the editor script loads after the WordPress block packages.

= 2.4.45 =
* The Insight Flex Layout Section block shows after a fresh install. The WPInsight category is registered before the block, and the editor script loads after the WordPress block packages.

= 2.4.44 =
* Version alignment only.

= 2.4.43 =
* The plugin folder is now insight-flex-layout-section, matching the text domain.

= 2.4.42 =
* The "If you need more" heading is its own heading, and the local plugins_api update info was removed so WordPress.org supplies updates.

= 2.4.41 =
* Plugin Check fixes for text domain, readme title, and the block category function name.

= 2.4.40 =
* Content distribution on inner sections (Start, Center, End, Between), new icons for those buttons and for the layout types, and Guide plus readme text for Content distribution.

= 2.4.39 =
* Settings: checkbox “Respect theme wrapper”, off by default. When on, a full-width section with Compensate root padding uses the live left and right padding of .entry-content-wrap.

= 2.4.38 =
* Version bump.

= 2.4.37 =
* Version bump.

= 2.4.36 =
* Version bump.

= 2.4.35 =
* Version bump.

= 2.4.34 =
* License tab links to support at https://wpinsight.eu/support/. This free plugin does not use a license key.

= 2.4.33 =
* Version bump.

= 2.4.32 =
* Version bump.

= 2.4.31 =
* Free edition: Flex Layout Section, without license, conditional display, dynamic background, dynamic overlay, or sticky.
* Hide per device, a fixed overlay URL, and custom max-width on tablet and mobile are included.
* Block name remains `bb/layout-div`.
