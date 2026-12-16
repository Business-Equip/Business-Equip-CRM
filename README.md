# Business Equip CRM

A lightweight WordPress CRM plugin for Business Equip. It manages Organisations, Contacts, Projects, Products, Actions and Notes through a single front-end shortcode, `[be_crm]`.

No build step is needed: upload the plugin folder and activate it.

## Usage

1. Activate the plugin.
2. Create a page (for example "CRM") and add the shortcode `[be_crm]`.
3. Visit the page while logged in as an Administrator.

Templates can be overridden by copying a file from `templates/` into `your-theme/business-equip-crm/`.

## Requirements

- WordPress 6.2 or later
- PHP 8.0 or later

## Access

Only users with the `manage_be_crm` capability can use the CRM. It is given to Administrators when the plugin is activated.

## Data

Data is stored in custom tables (prefix `wp_be_crm_`):

| Table | Purpose |
| --- | --- |
| `organisations` | Clients, prospects and suppliers |
| `contacts` | People, linked to an organisation |
| `projects` | Work for an organisation |
| `products` | Products a client has (Website, CRM, Database…), platform, live date, renewal price and cycle |
| `actions` | To-dos, linked to an organisation and optionally a project and/or product |
| `notes` | Notes on any record |
| `lookups` | Editable lists such as product types and platforms |

Records are hard-deleted. An organisation cannot be deleted while it still has linked records.

## Development

Composer is used for coding-standards tooling only.

```bash
composer install
composer lint   # WordPress Coding Standards + PHP 8 compatibility
```

Versioning follows [Semantic Versioning](https://semver.org/). See [CHANGELOG.md](CHANGELOG.md).
