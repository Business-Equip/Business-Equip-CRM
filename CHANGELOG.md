# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [0.2.0] - 2026-12-16

### Added
- `[be_crm]` shortcode: the single front-end entry point for the CRM.
- Access check: login form for visitors, "no permission" message for users without `manage_be_crm`.
- URL routing with `be_view` and `be_id` query arguments.
- Navigation for Dashboard, Organisations, Contacts, Projects, Products, Actions and Settings.
- Dashboard with record counts and a list of open actions (overdue highlighted).
- Template renderer with theme overrides in `{theme}/business-equip-crm/`.
- Plain CSS and vanilla JavaScript assets, loaded only on pages that use the shortcode.

## [0.1.0] - 2026-12-16

### Added
- Plugin bootstrap, namespaced classes and autoloader.
- Custom tables for organisations, contacts, projects, products, actions, notes and lookups, created and upgraded with `dbDelta`.
- `manage_be_crm` capability, granted to Administrators.
- Default product types (Website, CRM, Database, Other) and platforms (WP Engine, 20i, Other).
- PHPCS configuration for WordPress Coding Standards and PHP 8 compatibility.
