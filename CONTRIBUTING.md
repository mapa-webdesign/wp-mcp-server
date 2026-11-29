# Contributing to WP MCP Server

Thanks for helping! Every contribution counts: bug reports, ideas, docs, translations and code.

## Getting started

1. Fork the repository and create a branch from `main`.
2. Set up a local WordPress (e.g. [wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/), LocalWP or DDEV) and symlink or copy the plugin into `wp-content/plugins/`.
3. Create an Application Password and connect an MCP client (see README), or test with the [MCP Inspector](https://github.com/modelcontextprotocol/inspector).

## Guidelines

- Follow the [WordPress PHP Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/).
- Keep PHP 7.4 compatibility.
- **Every tool must check capabilities** for the exact object it touches (`edit_post`, `delete_post`, …), not just a general role check.
- Sanitize all input, never return secrets (passwords, keys, e-mail addresses) in tool output.
- Write tools must set `'write' => true` so read-only mode can hide them.
- Keep the plugin neutral: no vendor-specific features, tracking or external calls.
- One feature or fix per pull request, with a short description of how you tested it.

## Good first contributions

Look for issues labelled [`good first issue`](https://github.com/mapa-webdesign/wp-mcp-server/labels/good%20first%20issue).

## Reporting security issues

Please do **not** open a public issue. Use GitHub's private *Report a vulnerability* feature in the Security tab.
