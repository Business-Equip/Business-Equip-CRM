# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [2.41.0] - 2026-12-31

### Added
- **Organisations by amount invoiced** on the financial summary: who was invoiced the most, excluding VAT, with buttons for this month, last month, the current year, last year and all, or between two dates. It starts with the top 10, and **Show more** adds the next 10 each time. The number of invoices opens the list of them.

## [2.40.1] - 2026-12-31

### Fixed
- The link to an email on an interaction opens it in Gmail, instead of "The conversation that you requested could not be loaded". Links already saved are corrected by the update.
- While an email is a draft, the interaction also has a link to the draft. It goes when the email is marked as sent.

Database version 21.

## [2.40.0] - 2026-12-31

### Added
- **Interactions**, next to Actions in the menu, records every email, phone call, video call and meeting: date, type, inbound or outbound, organisation, contact, topic, details, links and files. Files can be added on the form or on the interaction's page. A contact's page and an organisation's page list their interactions, newest first.
- **Emails written in the CRM are added to Interactions automatically**, with the text, the invoices attached and a link to the email in Gmail. The CRM saves drafts and cannot see when they are sent, so the interaction is marked as a draft until you press **Mark as sent**.
- **Email** link type, for interactions. The Website, Google Drive and Documentation link types can be used there too.
- `be_crm_form_fields` action, for adding to the add and edit forms.

### Changed
- A draft email no longer adds a note to the record, as the interaction holds the same details and more.
- An organisation cannot be deleted while it has interactions.
- Time entries on the same date are listed with the latest added first.

Database version 20.

## [2.39.0] - 2026-12-31

### Added
- **Export to Excel** on the **Written off invoices** report: an Excel file with a **Summary** sheet, giving the number of invoices and the total for each organisation, and an **Invoices** sheet listing every invoice with its dates and amounts. It follows the customer, date and search filters on the page.

## [2.38.0] - 2026-12-30

### Added
- **Email** on organisations and contacts writes an email and saves it as a draft in Gmail, for you to check and send there. For an organisation, choose its own address or that of any current contact; an address held on the contact's link to the organisation is used before their main one.
- **Email templates** and a **signature** under Settings. Write freely or start from a template, with the name, organisation, date and amounts filled in.
- **Statement of outstanding invoices** template: a table of the organisation's unpaid invoices from Xero, with the total, and each invoice attached as a PDF. Untick any invoice to leave it out. Invoices written off are never included, and the figures are updated from Xero first when they are more than 15 minutes old.
- A note on the record for each draft, with the address, subject and invoices attached.

Database version 19.

## [2.37.0] - 2026-12-30

### Added
- **Gmail** under Settings: connect the CRM to your Gmail mailbox, so that it can save draft emails there. The CRM only creates drafts and never sends. The setup steps are on the screen and in the README.

## [2.36.0] - 2026-12-30

### Added
- **Write off all overdue** above the invoices on an organisation's page writes off every overdue invoice of that organisation at once, including those not listed until **Show all**. It asks first, naming the invoices. The button is there while something is overdue.

## [2.35.0] - 2026-12-30

### Added
- **Written off invoices** report: every invoice written off, with a total for each organisation and overall, and the same filters for customer, dates and search as the invoice list. Open it from the financial summary, from an organisation's **Written off** box, or with **Written off** in the invoice list's status filter.
- The financial summary shows the total written off.
- **Write off** and **Restore** in the invoice list, also for customers in Xero that are not linked to an organisation.

### Fixed
- The invoice tables no longer make the page wider than the screen on phones.

## [2.34.0] - 2026-12-30

### Added
- **Write off** on each approved or paid invoice on an organisation's page. An invoice written off stays in the list, marked with the date, and is left out of every total: the organisation's boxes, the financial summary, the largest overdue balances and the invoice list. **Restore** counts it again.
- **Written off** box on each organisation with the total of its invoices written off.

Writing off is recorded in the CRM only. Xero is not changed, and updating the figures or reconnecting Xero does not lose it. Database version 18.

## [2.33.0] - 2026-12-28

### Added
- **Awaiting payment** in the invoice list's status filter: approved invoices that are not paid and not yet overdue.

## [2.32.0] - 2026-12-28

### Added
- Each box in the financial summary opens the **invoices** behind its figure: number, organisation, reference, dates, status, amount excluding VAT, VAT, total and what is outstanding, with a total at the bottom.
- Filters on that list for status, customer, dates and search, with quick choices for this and last month and year.

## [2.31.0] - 2026-12-28

### Changed
- The financial summary has moved from the dashboard to its own page, **Financial summary** in the menu after Time reports. It is in the menu while Xero is connected.

## [2.30.0] - 2026-12-28

### Added
- The invoiced boxes on the dashboard show how much of each month's invoices is paid and how much is outstanding, excluding VAT.

## [2.29.0] - 2026-12-28

### Added
- **Show more** under the largest overdue balances on the dashboard adds the next 10 each time, until all are shown.

## [2.28.0] - 2026-12-28

### Added
- **Financial summary on the dashboard**, from the figures updated daily from Xero: invoiced last month and this month to date (excluding VAT), VAT last month and this month, total outstanding and total overdue. Invoices in pounds only.
- The 10 customers with the largest overdue balances, with links to the organisation in the CRM and to Xero. Customers not linked to an organisation are included under their Xero name.
- A **Refresh** button that updates every customer straight away.

## [2.27.0] - 2026-12-28

### Changed
- **Xero figures are now kept in the database and updated once a day**, early in the morning, for every customer together. After the first time only changes are read, with everything read again once a week. Opening an organisation no longer calls Xero.
- **Refresh** on an organisation updates that one straight away.
- Settings shows when the figures were last updated.
- Disconnecting Xero, or uninstalling the plugin, deletes the stored figures.
- Database version 17 adds the `xero_documents` table.

## [2.26.0] - 2026-12-27

### Added
- **Xero column on the organisations list.** Organisations linked to Xero have an **Open in Xero** link, which opens their contact in a new tab.
- **Filter the organisations list** by Linked to Xero or Not linked to Xero.
- `be_crm_list_columns`, `be_crm_list_filters` and `be_crm_query_clause` filters for adding columns and filters to lists.

## [2.25.0] - 2026-12-27

### Added
- **Invoice totals from Xero** on each organisation's page: total invoiced, invoiced last year and invoiced this year to date. They cover approved and paid invoices, by calendar year and including VAT.

## [2.24.1] - 2026-12-27

### Fixed
- **Open in Xero** and the invoice number links led to a "can't show this page" error in Xero, because the "!" in the Xero organisation's code was encoded in the address.

## [2.24.0] - 2026-12-27

### Added
- **Outstanding balance and invoices from Xero on each organisation's page.** Shows the outstanding balance, the overdue amount and every sales invoice with its reference, dates, status, total and amount due. Invoice numbers open the invoice in Xero.
- **Link an organisation to its Xero contact** by searching Xero from the organisation's page.
- **Match organisations to Xero** under Settings suggests a Xero contact for every organisation not linked yet, by Xero link, name or email, and links the ones you tick.
- Figures are kept for 15 minutes to stay within Xero's limits. **Refresh** reads them again. If Xero cannot be reached, the last figures are shown with a warning.

### Changed
- Database version 16 adds `xero_tenant_id`, `xero_contact_id` and `xero_contact_name` to organisations.

## [2.23.0] - 2026-12-27

### Added
- **Xero section under Settings** for connecting the CRM to a Xero account: client ID, client secret, the redirect URI to enter in Xero, and buttons to connect, reconnect and disconnect. Only administrators can change it.
- The connection is read-only. The CRM asks Xero for read permissions only, refuses a connection that carries any other access, and only sends read requests for accounting data.
- The client secret and Xero sign-in tokens are encrypted in the database, and the secret is never shown again after saving.
- `be_crm_settings_sections` action for adding sections to the Settings screen.

## [2.22.0] - 2026-12-24

### Added
- **Links on organisations, contacts, projects and products**, as well as actions. Each record can have any number of links.
- **Link types.** Each link has a type chosen from a dropdown, such as Website, LinkedIn, Facebook, Instagram or Xero Account. Choosing **Other** shows a box for typing what the link is.
- **Link types under Settings.** Add, rename, reorder and deactivate link types, and tick which records each one can be used on.
- The AI tools can read and set links and their types on all five record types, and list the link types.

### Changed
- The Website field on organisations and the URL field on products are now links. Existing addresses are carried over as Website links, and the products list shows a Links column in place of URL.
- Links on actions use a link type instead of an optional name. Existing action links are kept as Other, with their name.
- Links show the type (or the name typed for Other) followed by the address.
- AI tools: `website` on organisations and `url` on products are replaced by `links`.
- Database version 15 adds the `links` table and `entities` on lookups. The old `website`, `url` and action `links` columns are left in place but no longer used.

## [2.21.0] - 2026-12-24

### Added
- **Make primary** button beside each current contact on an organisation's page. The primary contact is listed first.

### Changed
- **The primary contact is now held on the link to the organisation.** Each organisation has one primary contact, and choosing another replaces it. The same person can be primary at several organisations. A role that has ended is never primary.
- "Primary contact" is no longer a field on the contact, in the contacts list or in the AI contact tools. It is on contact roles instead.
- Database version 14 adds `is_primary` to `contact_roles` and carries over the existing ticks. Where an organisation had several, the most recently updated contact is kept and a note on the organisation names the others.

## [2.20.0] - 2026-12-24

### Added
- **An email for each organisation link.** A contact keeps its main email, and the link to an organisation can hold a different address used there. Contact and organisation pages show that address, or the main one when the link has none.
- Contact search (on the list and through the AI tools) also finds the addresses held on links.

### Changed
- Database version 13 adds `email` to `contact_roles`.

## [2.19.0] - 2026-12-24

### Added
- **Make main** button beside each of a contact's other current organisations. It makes that organisation the main one and sets the job title to the contact's role there. The earlier main organisation stays linked with its own role.
- `be_crm_update_data` filter for adjusting a record's values before an update is saved.

### Fixed
- Changing a contact's organisation on the edit form (or through the AI tools) without changing the job title no longer replaces the role they already have at the new organisation with the old job title. The job title now follows that role.

## [2.18.0] - 2026-12-24

### Added
- **Contacts at more than one organisation.** A new contact role links a contact to an organisation with a role and optional start and end dates. Use **Link to an organisation** on a contact, or **Link existing contact** on an organisation. Ended roles stay in the list as history.
- Contact pages list all their organisations, and organisation pages list everyone linked to them, with role, email, phone and dates. The contacts list shows a contact's other current organisations, and its organisation filter finds linked contacts too.
- AI tools to search, read, create and update contact roles.
- `be_crm_before_related` action and `be_crm_saved_url` filter.

### Changed
- A project can use any contact linked to its organisation, not only those whose main organisation it is.
- The organisation and job title on a contact are now the main ones. The job title and the role at the main organisation are kept in step.
- An organisation cannot be deleted while any contact is linked to it. Deleting a contact deletes its roles.
- Database version 12 adds the `contact_roles` table and gives every existing contact a role at its organisation, using the job title. Start dates are left empty.

## [2.17.0] - 2026-12-24

### Added
- **Links on actions.** An action can have any number of links, each with a URL and an optional name. Use "Add another link" and "Remove" on the action form. The action page shows the name (or the address when there is no name) and opens links in a new tab. `https://` is added when left out, and anything that is not a web address is reported. Action search also matches link names and addresses, and the AI tools can read and set the links.

### Changed
- Database version 11 adds `links` to actions.

## [2.16.0] - 2026-12-21

### Added
- **Files on projects.** A Files panel on each project uploads documents and images (several at once). Images show as a preview gallery (large images get a smaller preview copy), documents as a list with type, size, who uploaded them and when. Click to open (images and PDFs open in the browser), Download, or Delete.
- Files are private: they are stored outside the media library in `wp-content/uploads/be-crm-files/` with random names and a deny-all `.htaccess`, and are only sent to logged-in CRM users. File types follow WordPress's allowed upload types (so PHP and other scripts are refused), and the size limit is the site's upload limit, with a warning before uploading a file that is too large.
- A project's files are deleted with the project. Uninstalling with `BE_CRM_REMOVE_DATA` also removes the files folder.

### Fixed
- Uninstalling with `BE_CRM_REMOVE_DATA` now also drops the time entries table.

### Changed
- Database version 10 adds the `files` table.

## [2.15.0] - 2026-12-21

### Added
- **GitHub repositories on projects.** A new "GitHub repositories" box on the project form takes one repository per line, as `owner/repo` or any github.com link (https, `.git` or `git@github.com:` forms). They are saved as `owner/repo` and shown as links on the project. Project search also matches repository names, and the AI tools can read and set the list.

### Changed
- Database version 9 adds `github_repos` to projects.

## [2.14.0] - 2026-12-21

### Changed
- **Invoiced time keeps its value.** When a time entry is marked as invoiced (one at a time or in bulk), its hourly rate and amount are fixed at that moment, so later rate changes do not alter invoiced work. Time that is not invoiced is still valued at the current rate. Marking an entry as not invoiced frees it again.
- Database version 8 adds `invoiced_at`, `invoiced_rate` and `invoiced_amount` to time entries. Entries already marked as invoiced are fixed at the current rates when the update runs.

## [2.13.0] - 2026-12-21

### Added
- Time reports can show **any range of dates** ("Between dates" tab with From and To dates; Previous / Next move by the same number of days).
- **Quick periods** above the report: Today, Yesterday, This week, Last week, This month, Last month, This year and Last year. The one you are looking at is highlighted.

## [2.12.0] - 2026-12-21

### Added
- **Invoiced** tick box on time entries, shown in the Time list (with an Invoiced filter) and on each entry in the time report.
- **Bulk update** on the time report: "Mark all N entries as invoiced" / "Mark all as not invoiced" for everything the report shows, and with "Show each entry" ticked, a tick box per entry with "Select all", "Mark selected as invoiced" and "Mark selected as not invoiced".
- Time report filter for "Not invoiced yet" / "Invoiced only", an Invoiced total, and an Invoiced column in the CSV.

### Fixed
- Yes/No list filters (Billable, Primary contact) had no choices.

### Changed
- Database version 7 adds `invoiced` to time entries.

## [2.11.0] - 2026-12-21

### Added
- **Hourly rates.** Organisations and projects have an hourly rate. A new project starts with its client's rate (filled in as soon as you choose the organisation) and can be changed; a project saved without a rate takes the client's rate.
- Time reports show the **amount** for every line and client (billable time × the project's rate, or the client's rate when the project has none), a **Billable value** total, and a warning when billable time has no rate. The CSV adds Hourly rate and Amount columns.

### Changed
- Database version 6 adds `hourly_rate` to organisations and projects.

## [2.10.0] - 2026-12-21

### Added
- **Time reports** (new "Time reports" tab): time recorded in a day, week or month, grouped by client and broken down by project (with a line per action and "Other project work"), actions without a project, and general client time. Shows hours and minutes, decimal hours and billable time for every line and client, with total, billable and non-billable figures for the period.
- Previous / Next and a date picker to move between periods; filters for client, person and billable; "Show each entry" lists the individual entries with their descriptions.
- **Print** (prints just the report) and **Download CSV** (one row per entry, for invoicing in a spreadsheet).
- "Time report" button on an organisation's page opens this month's report for that client.

## [2.9.0] - 2026-12-21

### Added
- **Record time.** New Time entries (new "Time" tab): date, time spent, organisation (the client), optional project and/or action, work done, who it is recorded for and billable. Time can be typed as `1:30`, `1.5`, `1h 30m` or `45m` and is stored in minutes.
- "Record time" button on organisation, project and action pages, with the client, project and action filled in, today's date and you as the person. Time on an action is counted towards the action's project. Those pages also show the total time recorded and list their time entries.
- AI access: search, get, create and update time entries over MCP (`be-crm-search-time-entries`, `be-crm-get-time-entry`, `be-crm-create-time-entry`, `be-crm-update-time-entry`).

### Changed
- An organisation cannot be deleted while it has time entries. Deleting a project or action keeps its time, still recorded against the client.
- Database version 5 adds the `time_entries` table; it is created automatically on the next page load after updating.

## [2.8.0] - 2026-12-18

### Added
- "Show [25 / 50 / 100 / 250 / All] per page" under every list. The choice is remembered per list for each user (alongside the saved filters) and is kept when you click Clear.

## [2.7.0] - 2026-12-18

### Changed
- New sign-in screen for visitors who are not logged in: a centred card with the site icon (or the site's initial), "Sign in to the CRM", full-width fields, a blue Sign in button, "Keep me signed in" ticked by default and a "Forgotten your password?" link.

## [2.6.0] - 2026-12-18

### Added
- The back link on a record page now returns to where you came from. Open a project from an organisation and the link reads "← Organisation name" and goes back to it; open it from the Projects list and it goes back to the list (with its remembered filters). This works several levels deep (organisation → project → action), and survives editing, adding notes, "Mark done" and adding a linked record. Deleting a record also returns to where you came from.

## [2.5.0] - 2026-12-18

### Added
- Lists remember your last search and filters. Going back to Organisations, Contacts, Projects, Products or Actions shows the list as you last filtered it. **Clear** resets it. Each user has their own saved filters (stored in user meta).

## [2.4.2] - 2026-12-18

### Fixed
- The mobile "Menu" button showed above the tabs on wide screens. The general button style was overriding the rule that hides it; it now only appears below 700px wide.

## [2.4.1] - 2026-12-18

### Fixed
- "Translation loading for the business-equip-crm domain was triggered too early" notice after updating to 2.4.0. The database/role upgrade now runs on `init`, and the CRM AI assistant role name is stored untranslated.

## [2.4.0] - 2026-12-18

### Added
- **AI access over MCP.** The CRM registers 23 abilities with the WordPress Abilities API (WordPress 6.9+): describe the CRM, read the dashboard, and search, get, create and update organisations, contacts, projects, products and actions, plus add a note to any record. There are no delete abilities. Every ability requires the `manage_be_crm` capability.
- A dedicated **Business Equip CRM** MCP server at `/wp-json/be-crm/mcp`, created when the [MCP Adapter](https://github.com/WordPress/mcp-adapter) plugin is active. Each ability is its own MCP tool. The abilities are also public on the adapter's default server.
- New **CRM AI assistant** role with only the CRM capability, for the WordPress user an AI assistant signs in as (with an Application Password). The role is added automatically on the next page load after updating.
- Changes made through an update ability are written as a note on the record ("Updated by AI assistant: Status: Open → Done").
- Settings screen: **AI access (MCP)** panel showing whether the Abilities API, MCP Adapter and Application Passwords are available, the connection address and the setup steps.
- README: setup guide for Claude Desktop and Claude Code.

## [2.3.0] - 2026-12-17

### Added
- "Domain" is included in the default product types for new installs. Existing sites can add it under Settings → Product types (the domain import SQL also adds it if missing).

## [2.2.0] - 2026-12-17

### Added
- Products: **Environment** (PRD / STG / DEV), **Environment name**, **PHP version** and **WP version** fields. Environment type is shown in the list and can be filtered; environment name is searchable. The database is updated automatically on the next page load.

## [2.1.0] - 2026-12-17

### Added
- Products: new **URL** field (shown as a link, included in list and search). The database is updated automatically on the next page load after updating the plugin.

### Changed
- Products: "Name or domain" is now labelled **Name**.

## [2.0.0] - 2026-12-16

### Changed (breaking)
- Pages containing `[be_crm]` now use the plugin's own full-page app layout (`templates/app.php`) instead of the theme's templates. The theme's header, footer, stylesheets and scripts are not loaded on that page, so the CRM looks identical on any theme. `wp_head()` and `wp_footer()` still run.
- New CRM top bar with the site name, current user, "View site" and "Log out".
- Removed the "BE CRM full width" page template from 1.2.0; it is no longer needed.

### Added
- `[be_crm layout="theme"]` to show the CRM inside the theme's normal page instead.
- Base typography and form styles inside `.be-crm`, so headings, links and inputs no longer depend on the theme.
- The CRM stylesheet now loads in the page `<head>`, avoiding a flash of unstyled content.

## [1.2.0] - 2026-12-16

### Added
- "BE CRM full width" page template, chosen under Page → Template. It keeps the theme's header and footer and gives the CRM the full site width (up to 1600px). Classic themes: PHP template. Block themes: block template (WordPress 6.7+).

### Changed
- The CRM now simply fills the content area it is placed in. The automatic full-width breakout (CSS in 1.1.0, JavaScript in 1.1.1) has been removed because it mis-positioned the CRM on some themes. The `width` shortcode attribute is no longer used.

## [1.1.1] - 2026-12-16

### Fixed
- Full-width layout pushed the CRM off to the right with horizontal scrolling on themes that force their own content margins (block themes). The CRM is now stretched by measuring its position in the browser, so it lines up with the window edge on any theme with no horizontal scrollbar. Without JavaScript it stays inside the theme's column.
- Hidden form labels stay hidden even if the theme does not define `.screen-reader-text`.

## [1.1.0] - 2026-12-16

### Added
- `[be_crm]` now uses the full browser width by default, breaking out of the theme's content column (content capped at 1600px). Use `[be_crm width="content"]` to keep the old behaviour.

### Changed
- Dashboard: "Open actions" and "Upcoming annual renewals" are now side-by-side panels with a short explanation, and a single clear message when nothing is due.
- The CRM wrapper no longer outputs a nested `<main>` element inside the theme's own.

## [1.0.0] - 2026-12-16

### Added
- `uninstall.php`: removes the capability and settings; CRM data is only deleted when `BE_CRM_REMOVE_DATA` is defined.
- CRM page excluded from page caches (`DONOTCACHEPAGE`, no-cache headers) and marked `noindex`.
- Silence `index.php` files and `.gitattributes` so downloads contain only the plugin.
- Full README: installing, access, features, deleting rules, uninstalling and customising.

### Fixed
- Editing a product whose product type or platform has been deactivated keeps that value instead of clearing it.

## [0.9.0] - 2026-12-16

### Added
- Settings screen in the CRM for the editable lists: product types and platforms.
- Add, rename, reorder and deactivate entries. Inactive entries are hidden from new products but kept on existing ones.
- Entries used by products cannot be deleted; the settings screen shows how many products use each entry.

## [0.8.0] - 2026-12-16

### Added
- Notes on every record: organisations, contacts, projects, products and actions.
- Notes show the author and date, newest first, and can be deleted.
- A record's notes are deleted when the record is deleted.

## [0.7.0] - 2026-12-16

### Added
- Actions: title, organisation, project, product, assigned user, due date, priority, status and details.
- Actions can sit under a project, a product or both, and are listed on the organisation, project and product pages.
- "Mark done" / "Reopen" buttons on the dashboard and the action's page; completion time is recorded.
- Overdue actions highlighted on the dashboard; the actions list is sorted by due date.
- An organisation cannot be deleted while it has actions. Deleting a project or product unlinks its actions.

## [0.6.0] - 2026-12-16

### Added
- Products: name or domain, organisation, project, product type, platform, live since, renewal price, billing cycle (Monthly or Annual), renewal month (Annual only) and status.
- Product types and platforms come from the editable lookups lists.
- Dashboard lists active annual renewals for this month and next month.
- Products listed on their organisation's and project's pages.
- An organisation cannot be deleted while it has products. Deleting a project unlinks it from its products.

## [0.5.0] - 2026-12-16

### Added
- Projects: name, organisation, contact, status (Enquiry, Quoted, In progress, On hold, Complete), start date, due date, value and description.
- Contact dropdown is narrowed to the chosen organisation, and a contact from another organisation is rejected.
- Projects listed on their organisation's and contact's pages.
- An organisation cannot be deleted while it has projects. Deleting a contact unlinks it from its projects.

## [0.4.0] - 2026-12-16

### Added
- Contacts: first name, last name, organisation, job title, email, phone, mobile and primary-contact flag.
- Contacts listed on their organisation's page, with an "Add contact" link that preselects the organisation.
- An organisation cannot be deleted while it has contacts.

## [0.3.0] - 2026-12-16

### Added
- Generic record engine: list (search, filters, pagination), single view with related records, add/edit form and delete.
- Field types: text, email, URL, phone, textarea, select, date, money, checkbox, relation, lookup, user and month, with sanitising, validation and display formatting.
- Form handling on `template_redirect` with nonces, capability checks and Post/Redirect/Get; errors and entered values survive the redirect.
- Organisations: name, type, status, address, phone, email, website.
- Delete protection: records that still have linked records that block deletion cannot be deleted.
- Front-end JS: delete confirmation, show/hide dependent fields, filter dropdowns by organisation.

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
