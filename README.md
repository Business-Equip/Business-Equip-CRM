# Business Equip CRM

A lightweight WordPress CRM plugin for Business Equip. It manages **Organisations, Contacts, Projects, Products, Actions and Notes** from a single front-end shortcode, `[be_crm]`.

No build step is needed: upload the plugin folder and activate it.

## Requirements

- WordPress 6.2 or later
- PHP 8.0 or later

## Installing

1. Download the repository as a ZIP (or a release) and upload it under **Plugins → Add New → Upload Plugin**, or copy the folder into `wp-content/plugins/`.
2. Activate **Business Equip CRM**. The database tables are created automatically.
3. Create a page (for example "CRM"), add the shortcode `[be_crm]` and publish it.
4. Visit the page while logged in as an Administrator.

### How the CRM page looks

Any page containing `[be_crm]` is shown with the plugin's **own full-page layout**: a CRM top bar (site name, your name, "View site" and "Log out") and the CRM using the full width of the window. The theme's header, footer and styles are not used on that page, so the CRM looks and works the same whatever theme the site has. WordPress still runs normally there (admin bar, plugins hooked into `wp_head`/`wp_footer`).

To show the CRM inside the theme's normal page instead, use `[be_crm layout="theme"]`.

## Requirements

- WordPress 6.2 or later
- PHP 8.0 or later

## Installing

1. Download the repository as a ZIP (or a release) and upload it under **Plugins → Add New → Upload Plugin**, or copy the folder into `wp-content/plugins/`.
2. Activate **Business Equip CRM**. The database tables are created automatically.
3. Create a page (for example "CRM"), add the shortcode `[be_crm]` and publish it.
4. Visit the page while logged in as an Administrator.

### Making the CRM wider

The CRM fills whatever content area the theme gives it. If that is a narrow column, edit the CRM page and under **Page → Template** choose **BE CRM full width**. That template keeps the theme's header and footer but gives the CRM the full width of the site (up to 1600px).

- Classic themes: works on any WordPress 6.2+.
- Block themes: needs WordPress 6.7+.

Test on a staging copy of the site before installing on the live site.

## Access

Only users with the `manage_be_crm` capability can use the CRM. It is given to **Administrators** on activation. Visitors who are not logged in see a login form; other logged-in users see a "no permission" message.

The CRM page is automatically excluded from page caching and marked `noindex`.

## Features

| Area | What you can do |
| --- | --- |
| Dashboard | Record counts, open actions (overdue highlighted, "Mark done" button), annual renewals due this month and next |
| Organisations | Name, type, status, address, phone, email, website. Shows its contacts, projects, products, actions and notes |
| Contacts | Name, organisation, job title, email, phone, mobile, primary contact |
| Projects | Name, organisation, contact, status, start/due dates, value, description. Shows its products and actions |
| Products | Name, URL, organisation, project, product type, platform, environment (PRD/STG/DEV), environment name, PHP version, WP version, live since, renewal price, billing cycle, renewal month (annual only), status. Shows its actions |
| Actions | Title, organisation, optional project and/or product, assigned user, due date, priority, status, details. "Mark done" / "Reopen" |
| Notes | Add and delete notes on any record |
| Settings | Add, rename, reorder and deactivate product types and platforms |

Every list has search, filters and pagination. Dropdowns for contacts, projects and products are narrowed to the chosen organisation.

## Deleting

Records are permanently deleted.

- An **organisation** cannot be deleted while it still has contacts, projects, products or actions.
- Deleting a **contact, project or product** unlinks it from the records that pointed to it (for example, actions under a deleted product stay, without the product).
- A record's **notes** are deleted with it.
- A product type or platform that is in use cannot be deleted; untick "Active" to hide it instead.

## Uninstalling

Deleting the plugin removes its capability and settings but **keeps the CRM data**. To delete the data as well, add this to `wp-config.php` before deleting the plugin:

```php
define( 'BE_CRM_REMOVE_DATA', true );
```

## Customising

- **Templates:** copy any file from `templates/` into `your-theme/business-equip-crm/` to override it.
- **Styles:** all CSS is scoped to `.be-crm`. Colours are CSS variables (`--be-crm-accent` etc.) on `.be-crm`.
- **Hooks:**
  - `be_crm_saved` (`$entity_key, $id, $data`) and `be_crm_deleted` (`$entity_key, $id`) actions.
  - `be_crm_single_actions` and `be_crm_after_single` (`$entity, $record`) actions for adding to record pages.
  - `be_crm_render_view` filter to render a custom view, `be_crm_operations` filter to add form handlers, `be_crm_per_page` filter for list size.

## Data

Custom tables (prefix `wp_be_crm_`): `organisations`, `contacts`, `projects`, `products`, `actions`, `notes`, `lookups`.

## Development

Composer is used for coding-standards tooling only.

```bash
composer install
composer lint   # WordPress Coding Standards + PHP 8.0+ compatibility
```

Versioning follows [Semantic Versioning](https://semver.org/). See [CHANGELOG.md](CHANGELOG.md).
