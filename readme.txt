=== SharkConnect – AI MCP Connector ===
Contributors: wpsharkofficial
Tags: mcp, ai, abilities, claude, chatgpt
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn your site into an MCP server so AI apps can use the WordPress abilities you allow.

== Description ==

SharkConnect turns your WordPress site into a remote MCP (Model Context Protocol) server. AI apps such as Claude, ChatGPT, Cursor and VS Code can connect and use the abilities that WordPress core and your plugins register through the WordPress Abilities API.

* No other plugin needed. Uses the Abilities API built into WordPress 6.9+.
* Off by default. You switch it on and pick each ability AI apps can use.
* Every call runs as the WordPress user who signs in, with that user's permissions.
* Abilities marked as destructive cannot be turned on.
* Responses are never cached (`Cache-Control: no-store`).

Endpoint: `https://your-site.com/wp-json/sharkconnect/v1/mcp`

== Installation ==

1. Install and activate the plugin.
2. Go to Settings → SharkConnect, turn on AI access and tick the abilities you want to share.
3. Create an Application Password on your profile screen.
4. Add the endpoint URL to your AI app and send `Authorization: Basic base64(username:application-password)`.

== Frequently Asked Questions ==

= Can the AI change SharkConnect settings? =

No. Settings can only be saved from the admin screen by an administrator. They are not available over the REST API or MCP.

= Does it work without HTTPS? =

WordPress only allows Application Passwords over HTTPS, except on local development sites.

== Changelog ==

= 0.1.0 =
* First release: MCP endpoint, ability picker, Application Password sign-in.
