# Business Equip CRM

A lightweight WordPress CRM plugin for Business Equip. It manages **Organisations, Contacts, Projects, Products, Actions, Interactions, Notes and recorded time** from a single front-end shortcode, `[be_crm]`.

No build step is needed: upload the plugin folder and activate it.

## Requirements

- WordPress 6.2 or later (6.9 or later for AI access)
- PHP 8.0 or later
- For AI access: the [MCP Adapter](https://github.com/WordPress/mcp-adapter) plugin

## Installing

1. Download the repository as a ZIP (or a release) and upload it under **Plugins → Add New → Upload Plugin**, or copy the folder into `wp-content/plugins/`.
2. Activate **Business Equip CRM**. The database tables are created automatically.
3. Create a page (for example "CRM"), add the shortcode `[be_crm]` and publish it.
4. Visit the page while logged in as an Administrator.

### How the CRM page looks

Any page containing `[be_crm]` is shown with the plugin's **own full-page layout**: a CRM top bar (site name, your name, "View site" and "Log out") and the CRM using the full width of the window. The theme's header, footer and styles are not used on that page, so the CRM looks and works the same whatever theme the site has. WordPress still runs normally there (admin bar, plugins hooked into `wp_head`/`wp_footer`).

To show the CRM inside the theme's normal page instead, use `[be_crm layout="theme"]`.

Test on a staging copy of the site before installing on the live site.

## Access

Only users with the `manage_be_crm` capability can use the CRM. It is given to **Administrators** on activation, and to the **CRM AI assistant** role, which has no other permissions. Visitors who are not logged in see a login form; other logged-in users see a "no permission" message.

The CRM page is automatically excluded from page caching and marked `noindex`.

## Features

| Area | What you can do |
| --- | --- |
| Dashboard | Record counts, open actions (overdue highlighted, "Mark done" button), annual renewals due this month and next |
| Organisations | Name, type, status, address, phone, email, hourly rate, links. Shows its contacts, projects, products, actions, interactions, time entries and notes. "Record time" and "Time report" buttons |
| Contacts | Name, main organisation, job title, email, phone, mobile. Can be linked to any number of organisations, each with a role, an optional email and start and end dates, and whether they are its primary contact |
| Projects | Name, organisation, contact, status, start/due dates, value, hourly rate (starts as the client's rate), GitHub repositories (one per line, shown as links), description, links. Shows its products, actions and time entries, the total time recorded and a "Record time" button. **Files** panel for uploading documents and images |
| Products | Name, organisation, project, product type, platform, environment (PRD/STG/DEV), environment name, PHP version, WP version, live since, renewal price, billing cycle, renewal month (annual only), status, links. Shows its actions |
| Actions | Title, organisation, optional project and/or product, assigned user, due date, priority, status, details, links. "Mark done" / "Reopen". Shows its time entries, the total time recorded and a "Record time" button |
| Interactions | Emails, phone calls, video calls and meetings: date, type, inbound or outbound, organisation, contact, topic, details, links and files. Listed on the contact's and the organisation's page. Emails written in the CRM are added automatically |
| Time | Time entries: date, time spent, organisation (the client), optional project and/or action, work done, who it is recorded for, billable, invoiced. Time can be typed as `1:30`, `1.5`, `1h 30m` or `45m` |
| Time reports | Time recorded in a day, week or month, by client and broken down by project and action, with total, billable and non-billable time in hours and minutes and in decimal hours. Filter by client, person and billable; optionally list each entry; print or download as CSV for invoicing |
| Notes | Add and delete notes on any record |
| Links | Any number of web addresses on organisations, contacts, projects, products, actions and interactions. Each has a link type (Website, LinkedIn, Xero Account and so on), or Other with a free-text name |
| Settings | Add, rename, reorder and deactivate product types, platforms and link types, and choose which records each link type can be used on. AI access status and connection address |
| Xero | Outstanding balance, overdue amount and all sales invoices on each organisation, read from your Xero account (see below) |
| AI access | Claude and other AI assistants can search, read, create and edit records over MCP (see below) |

Every list has search, filters and pagination. Each list remembers your last search and filters until you click **Clear**, and how many records to show per page (25, 50, 100, 250 or All). Dropdowns for contacts, projects and products are narrowed to the chosen organisation.

## Contacts at several organisations

A contact has one **main organisation** and job title, and can be linked to as many others as needed. On the contact's page press **Link to an organisation**, or on the organisation's page press **Link existing contact**, then choose the role and, if you know them, the start and end dates.

- **History:** when someone leaves, edit the role and set its end date. It stays listed, greyed out. If someone changes role, end the old one and add a new one.
- **Email:** the contact holds the main address. If they use a different one at another organisation, enter it on that link. It is shown on both pages, and contact search finds it.
- **Projects** can use any contact linked to the project's organisation, including through an ended role.
- **Main organisation:** the contact's job title and their role there are kept in step, so changing one changes the other. To switch, press **Make main** beside another organisation on the contact's page: the job title changes to their role there, and the earlier organisation stays linked until you end or delete that role. Changing the organisation on the edit form does the same.
- **Primary contact:** each organisation has one. Press **Make primary** beside a person on the organisation's page to choose or replace it. The same person can be primary at several organisations.

## Recording interactions

Press **Add interaction** on a contact's or organisation's page, or under **Interactions** in the menu. The date starts as today, and from a contact's page the contact and their main organisation are filled in; change the organisation if it was about another one they are linked to. Leave the contact empty only when it was with the organisation in general, such as its shared email address.

- **Links:** paste the address of the email with the link type **Email**. Use any other type, or Other, for a recording or a shared document.
- **Files:** choose them on the form, or add them later on the interaction's page.
- **Emails written in the CRM** are added when the draft is created, with two links to Gmail: **Email** for once it has been sent, and **Draft** until then, which goes when you mark it as sent. They are marked **(draft)**, because the CRM cannot see when a draft is sent. Press **Mark as sent** on the interaction once it has gone, or delete the interaction if you discard the draft. The list can be filtered by **Draft, not sent yet**.

## Recording time and invoicing

Use **Record time** on an organisation, project or action (or **Time → Add time entry**). The form starts with today's date and you as the person, with the client, project and action filled in from where you started. Time on an action is counted towards the action's project automatically. Untick **Billable** for time you will not charge for.

**Time reports** shows the time recorded in a **day**, **week** (starting on the site's "Week starts on" day), **month** or **between any two dates**. Use **Previous** / **Next** to move between periods, pick any date, or use the quick periods: Today, Yesterday, This week, Last week, This month, Last month, This year and Last year. Each client gets its own table:

- **Project: name** with its total, then a line for each of its actions and "Other project work" for time on the project but not on an action
- **Action: name** for actions that are not part of a project
- **General work** for time recorded against the client only

Each line shows the time as hours and minutes, as decimal hours (for the invoice), how much of it is billable and its amount: billable time × the project's hourly rate, or the client's rate when the project has none. Filter by client, person, billable or invoiced, tick **Show each entry** to list the individual entries with their descriptions, then **Print** or **Download CSV** (one row per entry, opens in Excel).

**Marking time as invoiced:** filter the report to what you are invoicing (for example one client, last month, "Not invoiced yet") and press **Mark all N entries as invoiced**. To pick individual entries, tick **Show each entry**, tick the entries (or **Select all**) and press **Mark selected as invoiced** or **Mark selected as not invoiced**. Each time entry also has its own **Invoiced** tick box. When time is marked as invoiced, its rate and amount are fixed, so changing an hourly rate later only changes the value of time not yet invoiced.

## Xero

The CRM can read from your Xero account. The connection is **read-only**: it asks Xero for read permissions only, refuses to connect if the Xero app has any other access, and cannot add, change or delete anything in Xero.

### Connecting

You need to be an administrator of the site, and the site must use HTTPS.

1. In the CRM, open **Settings → Xero** and copy the **redirect URI** shown there.
2. Sign in to [Xero's developer site](https://developer.xero.com/app/manage) with your Xero login, press **New app**, choose **Web app** and paste the redirect URI. Use an app only for this CRM. Xero's free plan allows 1,000 requests a day, which is plenty for this.
3. On the app's **Configuration** page copy the client ID and generate a client secret. Paste both into the CRM and save.
4. Press **Connect to Xero**, sign in, choose your organisation and allow access.

The client secret and sign-in tokens are encrypted in the database with the site's keys from `wp-config.php`. If those keys change (for example after copying the site), enter the secret again and reconnect. Xero ends a connection that has not been used for 60 days; press **Connect to Xero** to start it again. **Disconnect** removes the CRM's access at Xero as well.

### Linking organisations

Each organisation in the CRM is linked to one contact in Xero.

- **All at once:** press **Match organisations to Xero** in the Xero settings. It suggests a contact where the organisation has a link to it in Xero, or where the name or email is the same. Check the ticks, then press **Link ticked organisations**. Matches on email alone start unticked.
- **One at a time:** on the organisation's page, under **Xero invoices**, press **Find in Xero** and pick the contact.

The organisations list has a **Xero** column with an **Open in Xero** link for each linked organisation, and a filter for those linked or not linked.

### What is shown

- **Outstanding balance:** what is still due on approved invoices, less any credit notes not used yet. Drafts and voided invoices are not counted. Overpayments and prepayments not yet allocated to an invoice are not included.
- **Overdue:** the part of it past its due date.
- **Total invoiced, last year and this year to date:** the value of approved and paid invoices by invoice date, including VAT and before any credit notes. Years are calendar years.
- **Written off:** the full value, including VAT, of invoices written off in the CRM (see below).
- **Invoices:** all sales invoices, newest first, including drafts, voided ones and those written off. The latest 10 are listed, with a link to show them all.

### Writing off invoices

Press **Write off** beside an approved or paid invoice on the organisation's page. The whole invoice is then left out of every total in the CRM: outstanding, overdue, invoiced and VAT, on the organisation and in the financial summary. Those figures can therefore differ from Xero, where nothing is changed. Press **Restore** to count it again. **Write off all overdue**, at the top of that column, does this for all of the organisation's overdue invoices at once; restore them one at a time. The buttons for one invoice are also in the invoice list opened from the financial summary.

The **Written off invoices** report lists them all, with a total for each organisation. Open it from the line under the boxes in the financial summary, or from an organisation's **Written off** box.

**Export to Excel** on that report downloads it as an `.xlsx` file with two sheets: **Summary**, with the total for each organisation, and **Invoices**, with every invoice. It follows the filters on the page, and includes the invoices on all pages of the list. It needs PHP's zip extension on the server.

Write-offs are kept when the figures are updated, when Xero is disconnected and reconnected, and when the plugin is deleted and installed again. If the invoice is later paid or credited in Xero it stays written off until restored. If it is voided in Xero it is shown as voided.

### Financial summary

**Financial summary** in the menu, there while Xero is connected, shows the figures for every customer in Xero, linked to an organisation or not:

- **Invoiced** last month and this month to date, excluding VAT, and how much of it is paid and outstanding. A part payment counts as paying the same share of the VAT, and an amount settled with a credit note counts as paid.
- **VAT** last month and this month to date, on invoices raised in the month. This is a guide and not a VAT return: it leaves out credit notes and purchases, and goes by invoice date rather than payment date.
- **Outstanding** and **Overdue**, including VAT. Outstanding is less any unused credit notes.
- The 10 customers with the **largest overdue balances**. **Show more** adds the next 10 each time.
- **Organisations by amount invoiced**, excluding VAT: the top 10, with **Show more** for the next 10. Choose this month, last month, the current year, last year, all, or two dates. Invoices count by their date, paid or not, before any credit notes. Those written off do not count.

Invoices count by their date once approved, paid or not. Drafts and voided invoices do not count. Only invoices in pounds are included.

Press a box for the **invoices** behind its figure, with totals that match it. The list can be filtered by status, customer, invoice date and text in the number, reference or name. **Outstanding** also lists unused credit notes, which reduce the total. **Awaiting payment** lists only those not yet overdue.

### When figures are updated

Invoices and unused credit notes are copied into the CRM's database once a day, soon after 5am in the site's time zone, for every customer in Xero together. After the first time only changes are read (a few of Xero's 1,000 free requests a day), and once a week everything is read again. Press **Refresh** on an organisation to update it straight away, which takes 2 requests. **Refresh** on the financial summary updates every customer.

The update is a WordPress scheduled task, so on a quiet site it runs at the first visit after 5am. If Xero cannot be reached it tries again an hour later, and the last figures stay on show.

Only numbers, references, dates, statuses, customer names and amounts are stored, not the lines of each invoice. Disconnecting Xero deletes them. They are not available to AI assistants.

### Staging

A staging copy of the site has its own redirect URI. Add it to the Xero app too, or leave Xero unconnected there.

## Gmail

The CRM can save draft emails in one Gmail mailbox. You check and send each draft in Gmail. **The CRM never sends email.**

Google has no permission for drafts alone. The narrowest one that allows them is "Manage drafts and send emails", so Google's consent page mentions sending too. The plugin contains no code that sends, and this permission does not let it read your other mail.

### Connecting

You need to be an administrator of the site, and the site must use HTTPS. The same steps, with links, are in the CRM under **Settings → Gmail**.

1. Create a project in [Google Cloud](https://console.cloud.google.com/projectcreate), signed in with the Google account you send email from.
2. Turn on the [Gmail API](https://console.cloud.google.com/apis/library/gmail.googleapis.com) for that project.
3. Open [Google Auth Platform](https://console.cloud.google.com/auth/overview) and press **Get started**. For the audience choose **Internal** if it is offered (it needs Google Workspace), otherwise **Personal**. With **External**, Google ends the connection every 7 days while the app is in testing.
4. Under **Clients**, create a client of type **Web application** with the redirect URI shown in the CRM.
5. Paste the client ID and secret into the CRM and save. Google shows the secret only once.
6. Press **Connect to Gmail** and allow access.

If Google Workspace blocks the app, a Workspace administrator has to allow it in the Google Admin console under **Security → Access and data control → API controls**.

The client secret and sign-in tokens are encrypted in the database with the site's keys from `wp-config.php`, as for Xero. **Disconnect** removes the CRM's access at Google as well. A staging copy of the site has its own redirect URI.

### Writing an email

Press **Email** on an organisation or contact.

- **To:** for an organisation, its own address or any of its current contacts with an address. If the contact has an address on their link to that organisation, that one is used, otherwise their main address. For a contact with several organisations, **About** chooses which one the email is about.
- **Template:** pick one, or write your own. You can change the text before creating the draft.
- **Outstanding invoices:** shown when the organisation is linked to Xero. These are approved invoices not fully paid, due or not, without those written off. Tick the ones to put in the statement and to attach.

**Create draft in Gmail** saves the email in Gmail's Drafts and adds it to **Interactions** as a draft. If anything goes wrong, such as an invoice that cannot be read from Xero, no draft is created and your text is kept.

Invoice PDFs come from Xero with its read-only access, one request each, and are not stored in the CRM. Up to 20 can be attached to one email.

### Templates and signature

Edit these under **Settings → Email templates**. A statement template is there to start with. In the subject and message you can use:

| Placeholder | Becomes |
| --- | --- |
| `{first_name}` | First name of the contact, or "there" for an organisation's own address |
| `{name}` | Full name of the contact or organisation |
| `{organisation}` | Name of the organisation |
| `{date}` | Today's date |
| `{statement}` | Table of the ticked invoices with the total (message only) |
| `{outstanding}` | The total alone |

Unused credit notes are taken off the total when all invoices are ticked. Gmail does not add your Gmail signature to drafts made by other programs, so enter one here.

## AI access (MCP)

An AI assistant such as Claude can work with the CRM through the [Model Context Protocol](https://modelcontextprotocol.io) (MCP). It can **search, read, create and edit** organisations, contacts, contact roles, projects, products, actions, interactions and time entries, add notes, and read the dashboard. It **cannot delete** anything.

The plugin registers its actions with the WordPress **Abilities API** (built into WordPress 6.9+), and the official **MCP Adapter** plugin turns them into MCP tools. The CRM adds its own MCP server with one tool per action, so the assistant sees them straight away.

The status of each part, and the connection address for your site, are shown on the CRM's **Settings** screen under **AI access (MCP)**.

### What the assistant can do

| Tool | What it does |
| --- | --- |
| `be-crm-describe-crm` | Record types, fields, allowed values, product types, platforms, link types and users (with IDs). The assistant should call this first. |
| `be-crm-get-dashboard` | Record counts, next open actions (overdue first), annual renewals this month and next |
| `be-crm-search-…` | Search organisations, contacts, contact roles, projects, products, actions, interactions or time entries, with exact-match filters, sorting and paging |
| `be-crm-get-…` | One record with all its fields, its linked records and its notes |
| `be-crm-create-…` | Create a record. The same validation as the CRM forms applies. |
| `be-crm-update-…` | Change only the fields given. Each change is written as a note on the record, e.g. "Updated by AI assistant: Status: Open → Done". |
| `be-crm-add-note` | Add a note to any record |

Every tool checks that the signed-in user has the `manage_be_crm` capability.

### Setting it up

1. **Install the MCP Adapter plugin.** Download `mcp-adapter.zip` from the [latest release](https://github.com/WordPress/mcp-adapter/releases/latest) and upload it under **Plugins → Add New Plugin → Upload Plugin**, then activate it. (Use the release zip, not GitHub's "Download ZIP" button, which leaves out files the plugin needs.)
2. **Create a user for the assistant.** Under **Users → Add New User**, create a user such as `crm-ai` with the role **CRM AI assistant**. That role (added by this plugin) can use the CRM and nothing else on the site, so the assistant cannot change posts, plugins or settings. Records it creates show it as their creator.
3. **Create an Application Password.** Edit that user, scroll to **Application Passwords**, enter a name such as "Claude on my laptop", click **Add New Application Password** and copy the password. WordPress shows it only once. Application Passwords need the site to run on HTTPS.
4. **Connect Claude.** The connection address is shown on the CRM Settings screen. It is normally `https://your-site/wp-json/be-crm/mcp`.

   **Claude Desktop** (needs [Node.js](https://nodejs.org) on the computer): open **Settings → Developer → Edit Config** and add:

   ```json
   {
     "mcpServers": {
       "business-equip-crm": {
         "command": "npx",
         "args": ["-y", "@automattic/mcp-wordpress-remote@latest"],
         "env": {
           "WP_API_URL": "https://your-site/wp-json/be-crm/mcp",
           "WP_API_USERNAME": "crm-ai",
           "WP_API_PASSWORD": "xxxx xxxx xxxx xxxx xxxx xxxx"
         }
       }
     }
   }
   ```

   Save the file and restart Claude Desktop.

   **Claude Code**: turn the username and password into a Basic auth header, then add the server:

   ```bash
   printf 'crm-ai:xxxx xxxx xxxx xxxx xxxx xxxx' | base64 | tr -d '\n'
   claude mcp add --transport http business-equip-crm https://your-site/wp-json/be-crm/mcp \
     --header "Authorization: Basic PASTE_THE_BASE64_HERE"
   ```

   The claude.ai website and mobile apps cannot connect yet: they only accept connectors that sign in with OAuth, which WordPress does not provide.
5. **Test it.** In a new chat ask: "Describe my Business Equip CRM". Claude should call `be-crm-describe-crm`.

### Staying in control

- Revoke the Application Password (on the user's profile) to cut a device off at once, or delete the user to stop all AI access.
- Use one Application Password per device so you can revoke one without the others.
- The abilities are also listed on the MCP Adapter's default server (`/wp-json/mcp/mcp-adapter-default-server`) for clients that use it.
- If you get "401 Unauthorized", check the username and password; some Apache hosts strip the `Authorization` header and need the standard WordPress `.htaccess` rules.
- If the site uses plain permalinks, the address is `https://your-site/?rest_route=/be-crm/mcp`.

## Deleting

Records are permanently deleted.

- An **organisation** cannot be deleted while it still has linked contacts, projects, products, actions, interactions or time entries.
- Deleting a **contact, project or product** unlinks it from the records that pointed to it (for example, actions under a deleted product stay, without the product, and time recorded on a deleted project or action stays with the client).
- Deleting a **contact** also deletes its roles.
- A record's **notes** are deleted with it, and the **files** of a project or interaction too.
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
  - `be_crm_form_fields` (`$entity, $errors`) action for adding to the add and edit forms.
  - `be_crm_before_related` (`$entity, $record`) action for adding panels above a record's related records.
  - `be_crm_update_data` filter (`$data, $entity, $existing`) for adjusting an existing record's values before saving.
  - `be_crm_saved_url` filter (`$url, $entity, $id`) for where to go after saving a record.
  - `be_crm_saved` also fires for records created or changed through the AI abilities.
  - `be_crm_new_record_values` filter (`$values, $entity`) for the starting values of a new record's form.
  - `be_crm_list_columns` and `be_crm_list_filters` filters (`$items, $entity`) for extra columns and filters on lists, with `be_crm_query_clause` (`$clause, $column, $value, $entity`) for a filter's SQL.
  - `be_crm_settings_sections` action for adding sections to the Settings screen.
  - `be_crm_render_view` filter to render a custom view, `be_crm_operations` filter to add form handlers, `be_crm_per_page` filter for list size.

## Data

Custom tables (prefix `wp_be_crm_`): `organisations`, `contacts`, `contact_roles` (links contacts to organisations), `projects`, `products`, `actions`, `interactions`, `time_entries` (time stored as whole minutes), `notes`, `links`, `files`, `lookups`, `xero_documents` (a copy of figures from Xero), `xero_write_offs` (invoices written off in the CRM), `email_templates`. Uploaded files are kept in `wp-content/uploads/be-crm-files/` (random names, deny-all `.htaccess`) and served only to CRM users. On Nginx hosts such as WP Engine, ask the host to deny direct access to that folder as well.

## Development

Composer is used for coding-standards tooling only.

```bash
composer install
composer lint   # WordPress Coding Standards + PHP 8.0+ compatibility
```

Versioning follows [Semantic Versioning](https://semver.org/). See [CHANGELOG.md](CHANGELOG.md).
