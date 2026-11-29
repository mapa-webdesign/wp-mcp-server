=== WP MCP Server ===
Contributors: mapawebdesign
Tags: mcp, ai, claude, rest api, model context protocol
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn your WordPress site into a Model Context Protocol (MCP) server so AI assistants can read and manage your content securely.

== Description ==

WP MCP Server adds a Model Context Protocol endpoint (Streamable HTTP) to your site. AI assistants such as Claude can then list, read, create and update posts, pages, custom post types, terms and media.

* Self-hosted: no external service or account.
* Authentication with WordPress Application Passwords.
* Every action is checked against the user's own capabilities.
* New content is saved as a draft by default.
* Read-only mode and per-tool switches.
* Extensible via the `wp_mcp_server_tools` filter.

Development happens on GitHub: https://github.com/mapa-webdesign/wp-mcp-server

== Installation ==

1. Upload the plugin and activate it.
2. Open Settings → MCP Server to see the endpoint URL.
3. Create an Application Password in your profile and add it to your MCP client as a Basic Authorization header.

== Frequently Asked Questions ==

= Can the AI do anything on my site? =

No. It acts as the WordPress user it authenticates as and can only do what that user is allowed to do. Use a dedicated Editor or Author account and enable read-only mode if you only want reading.

= I always get a 401 error. =

Some servers strip the Authorization header. Add `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1` to your .htaccess.

== Changelog ==

= 0.1.0 =
* First public release.
