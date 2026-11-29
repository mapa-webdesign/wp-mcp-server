# SiteLink MCP

Turn any WordPress site into a [Model Context Protocol](https://modelcontextprotocol.io) (MCP) server. AI assistants such as Claude can then read and manage your posts, pages, media and taxonomies through one secure endpoint.

- **Self-hosted.** No external service, no account, no paid tier.
- **Uses WordPress's own security.** Authentication via built-in Application Passwords; every action is checked against the user's capabilities.
- **Safe defaults.** New content is created as a draft. Read-only mode and per-tool switches in the settings.
- **Extensible.** Add your own tools with one filter.

> Status: early (0.1.0). Feedback and contributions are very welcome.

## Requirements

- WordPress 6.2+
- PHP 7.4+
- HTTPS (Application Passwords require it, except on local development sites)

## Installation

1. Download this repository as a ZIP (or clone it) into `wp-content/plugins/sitelink-mcp`.
2. Activate **SiteLink MCP** in *Plugins*.
3. Go to *Settings → MCP Server* to see your endpoint URL.

## Connecting a client

The endpoint uses the MCP **Streamable HTTP** transport:

```
https://example.com/wp-json/sitelink-mcp/v1/mcp
```

1. In *Users → Profile → Application Passwords*, create a new password. Ideally use a dedicated user with the *Editor* or *Author* role.
2. Send it as an HTTP Basic `Authorization` header.

**Claude Code**

```bash
claude mcp add --transport http wordpress https://example.com/wp-json/sitelink-mcp/v1/mcp \
  --header "Authorization: Basic $(printf 'USERNAME:xxxx xxxx xxxx xxxx xxxx xxxx' | base64)"
```

**Any client that takes a JSON config**

```json
{
  "mcpServers": {
    "wordpress": {
      "type": "http",
      "url": "https://example.com/wp-json/sitelink-mcp/v1/mcp",
      "headers": { "Authorization": "Basic BASE64_OF_USERNAME:APP_PASSWORD" }
    }
  }
}
```

> **Tip:** Some Apache/CGI setups strip the `Authorization` header. If you always get a 401, add this to `.htaccess`:
> `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1`

## Tools

| Tool | What it does | Required capability |
|---|---|---|
| `get_site_info` | Site name, URL, language, timezone, post types, taxonomies, current user | `read` |
| `list_posts` | List/search any post type, with paging | `edit_posts` |
| `get_post` | Full post incl. raw content, terms, featured image | `edit_post` |
| `create_post` | Create a post/page/CPT (draft by default) | type's `create_posts` |
| `update_post` | Change only the given fields | `edit_post` |
| `delete_post` | Trash, or delete permanently with `force` | `delete_post` |
| `list_terms` | Categories, tags, custom taxonomies | `edit_posts` |
| `create_term` | Create a term | taxonomy's `edit_terms` |
| `list_media` | Browse the media library | `upload_files` |
| `upload_media_from_url` | Sideload a file from a public URL | `upload_files` |
| `update_media` | Title, alt text, caption, description | `edit_post` |
| `list_users` | IDs, names, roles (no e-mail addresses) | `list_users` |
| `list_plugins` | Installed plugins and status | `activate_plugins` |

Publishing (`publish`, `future`, `private`) additionally requires the post type's `publish_posts` capability.

## Adding your own tools

```php
add_filter( 'sitelink_mcp_tools', function ( $tools ) {
	$tools['count_comments'] = array(
		'description' => 'Count approved comments on the site.',
		'inputSchema' => array( 'type' => 'object', 'properties' => new stdClass() ),
		'capability'  => 'moderate_comments',
		'write'       => false,
		'callback'    => function ( array $args ) {
			return array( 'approved' => (int) wp_count_comments()->approved );
		},
	);
	return $tools;
} );
```

Throw `SiteLinkMCP\Tool_Error` (or return a `WP_Error`) to send an error message back to the model.

## Hooks

| Hook | Type | Purpose |
|---|---|---|
| `sitelink_mcp_tools` | filter | Add, change or remove tools |
| `sitelink_mcp_required_capability` | filter | Capability needed to use the endpoint at all (default `edit_posts`) |
| `sitelink_mcp_instructions` | filter | Instructions sent to the client on `initialize` |

## Security notes

- The assistant can never do more than the WordPress user it authenticates as.
- Content is saved through `wp_insert_post()`, so users without `unfiltered_html` get the usual KSES filtering.
- `upload_media_from_url` uses `wp_safe_remote_get()`, which blocks requests to local and private network addresses.
- Found a vulnerability? Please report it privately via GitHub's *Report a vulnerability* button, not as a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Ideas, bug reports and pull requests are welcome.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
