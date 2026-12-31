<?php
/**
 * Database schema definitions.
 *
 * Column definitions are written in the strict format dbDelta() expects:
 * one column per line, two spaces after PRIMARY KEY, and KEY not INDEX.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Table names and column definitions.
 */
final class Schema {

	/**
	 * Prefix added after the WordPress table prefix.
	 */
	public const TABLE_PREFIX = 'be_crm_';

	/**
	 * Full table name for a short table key, e.g. 'organisations'.
	 *
	 * @param string $name Short table name.
	 * @return string
	 */
	public static function table_name( string $name ): string {
		global $wpdb;

		return $wpdb->prefix . self::TABLE_PREFIX . $name;
	}

	/**
	 * Column definitions shared by every table.
	 *
	 * @return string
	 */
	private static function audit_columns(): string {
		return 'created_at datetime NOT NULL,
updated_at datetime NOT NULL,
created_by bigint(20) unsigned NOT NULL DEFAULT 0,';
	}

	/**
	 * All table definitions, keyed by short table name.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		$audit = self::audit_columns();

		return array(
			// website is no longer used: since database version 15 it is held in links.
			'organisations'   => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(191) NOT NULL,
type varchar(20) NOT NULL DEFAULT 'client',
address_1 varchar(191) NOT NULL DEFAULT '',
address_2 varchar(191) NOT NULL DEFAULT '',
town varchar(100) NOT NULL DEFAULT '',
county varchar(100) NOT NULL DEFAULT '',
postcode varchar(20) NOT NULL DEFAULT '',
phone varchar(50) NOT NULL DEFAULT '',
email varchar(191) NOT NULL DEFAULT '',
website varchar(191) NOT NULL DEFAULT '',
hourly_rate decimal(10,2) DEFAULT NULL,
status varchar(20) NOT NULL DEFAULT 'active',
xero_tenant_id varchar(36) NOT NULL DEFAULT '',
xero_contact_id varchar(36) NOT NULL DEFAULT '',
xero_contact_name varchar(255) NOT NULL DEFAULT '',
{$audit}
PRIMARY KEY  (id),
KEY name (name),
KEY type (type),
KEY status (status)",

			// is_primary here is no longer used: since database version 14 it is held on contact_roles.
			'contacts'        => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
organisation_id bigint(20) unsigned NOT NULL,
first_name varchar(100) NOT NULL DEFAULT '',
last_name varchar(100) NOT NULL DEFAULT '',
job_title varchar(100) NOT NULL DEFAULT '',
email varchar(191) NOT NULL DEFAULT '',
phone varchar(50) NOT NULL DEFAULT '',
mobile varchar(50) NOT NULL DEFAULT '',
is_primary tinyint(1) unsigned NOT NULL DEFAULT 0,
{$audit}
PRIMARY KEY  (id),
KEY organisation_id (organisation_id),
KEY last_name (last_name)",

			'contact_roles'   => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
contact_id bigint(20) unsigned NOT NULL,
organisation_id bigint(20) unsigned NOT NULL,
role varchar(100) NOT NULL DEFAULT '',
email varchar(191) NOT NULL DEFAULT '',
is_primary tinyint(1) unsigned NOT NULL DEFAULT 0,
start_date date DEFAULT NULL,
end_date date DEFAULT NULL,
{$audit}
PRIMARY KEY  (id),
KEY contact_organisation (contact_id,organisation_id),
KEY organisation_id (organisation_id)",

			'projects'        => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
organisation_id bigint(20) unsigned NOT NULL,
contact_id bigint(20) unsigned DEFAULT NULL,
name varchar(191) NOT NULL,
description text NULL,
status varchar(20) NOT NULL DEFAULT 'enquiry',
start_date date DEFAULT NULL,
due_date date DEFAULT NULL,
value decimal(10,2) DEFAULT NULL,
hourly_rate decimal(10,2) DEFAULT NULL,
github_repos text NULL,
{$audit}
PRIMARY KEY  (id),
KEY organisation_id (organisation_id),
KEY contact_id (contact_id),
KEY status (status)",

			// url is no longer used: since database version 15 it is held in links.
			'products'        => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
organisation_id bigint(20) unsigned NOT NULL,
project_id bigint(20) unsigned DEFAULT NULL,
product_type_id bigint(20) unsigned DEFAULT NULL,
name varchar(191) NOT NULL,
url varchar(255) NOT NULL DEFAULT '',
platform_id bigint(20) unsigned DEFAULT NULL,
environment_type varchar(3) NOT NULL DEFAULT '',
environment_name varchar(100) NOT NULL DEFAULT '',
php_version varchar(10) NOT NULL DEFAULT '',
wp_version varchar(20) NOT NULL DEFAULT '',
live_since date DEFAULT NULL,
renewal_price decimal(10,2) DEFAULT NULL,
billing_cycle varchar(10) NOT NULL DEFAULT 'monthly',
renewal_month tinyint(2) unsigned DEFAULT NULL,
status varchar(20) NOT NULL DEFAULT 'active',
{$audit}
PRIMARY KEY  (id),
KEY organisation_id (organisation_id),
KEY project_id (project_id),
KEY product_type_id (product_type_id),
KEY platform_id (platform_id),
KEY environment_name (environment_name),
KEY status (status)",

			'actions'         => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
organisation_id bigint(20) unsigned NOT NULL,
project_id bigint(20) unsigned DEFAULT NULL,
product_id bigint(20) unsigned DEFAULT NULL,
title varchar(191) NOT NULL,
description text NULL,
assigned_to bigint(20) unsigned DEFAULT NULL,
due_date date DEFAULT NULL,
priority varchar(10) NOT NULL DEFAULT 'normal',
status varchar(10) NOT NULL DEFAULT 'open',
completed_at datetime DEFAULT NULL,
{$audit}
PRIMARY KEY  (id),
KEY organisation_id (organisation_id),
KEY project_id (project_id),
KEY product_id (product_id),
KEY assigned_to (assigned_to),
KEY status_due (status,due_date)",

			'interactions'    => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
organisation_id bigint(20) unsigned NOT NULL,
contact_id bigint(20) unsigned DEFAULT NULL,
interaction_date date NOT NULL,
type varchar(20) NOT NULL DEFAULT '',
direction varchar(10) NOT NULL DEFAULT '',
topic varchar(191) NOT NULL,
details longtext NULL,
is_draft tinyint(1) unsigned NOT NULL DEFAULT 0,
{$audit}
PRIMARY KEY  (id),
KEY organisation_date (organisation_id,interaction_date),
KEY contact_date (contact_id,interaction_date),
KEY interaction_date (interaction_date)",

			'time_entries'    => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
organisation_id bigint(20) unsigned NOT NULL,
project_id bigint(20) unsigned DEFAULT NULL,
action_id bigint(20) unsigned DEFAULT NULL,
user_id bigint(20) unsigned DEFAULT NULL,
work_date date NOT NULL,
minutes int(10) unsigned NOT NULL DEFAULT 0,
description varchar(255) NOT NULL DEFAULT '',
billable tinyint(1) unsigned NOT NULL DEFAULT 1,
invoiced tinyint(1) unsigned NOT NULL DEFAULT 0,
invoiced_at datetime DEFAULT NULL,
invoiced_rate decimal(10,2) DEFAULT NULL,
invoiced_amount decimal(10,2) DEFAULT NULL,
{$audit}
PRIMARY KEY  (id),
KEY organisation_date (organisation_id,work_date),
KEY project_id (project_id),
KEY action_id (action_id),
KEY user_id (user_id),
KEY work_date (work_date),
KEY invoiced (invoiced)",

			'notes'           => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
object_type varchar(20) NOT NULL,
object_id bigint(20) unsigned NOT NULL,
note longtext NOT NULL,
{$audit}
PRIMARY KEY  (id),
KEY object (object_type,object_id)",

			'links'           => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
object_type varchar(20) NOT NULL,
object_id bigint(20) unsigned NOT NULL,
type_id bigint(20) unsigned NOT NULL DEFAULT 0,
name varchar(191) NOT NULL DEFAULT '',
url text NOT NULL,
{$audit}
PRIMARY KEY  (id),
KEY object (object_type,object_id),
KEY type_id (type_id)",

			'files'           => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
object_type varchar(20) NOT NULL,
object_id bigint(20) unsigned NOT NULL,
file_name varchar(255) NOT NULL,
preview_name varchar(255) NOT NULL DEFAULT '',
original_name varchar(255) NOT NULL,
mime_type varchar(100) NOT NULL DEFAULT '',
file_size bigint(20) unsigned NOT NULL DEFAULT 0,
{$audit}
PRIMARY KEY  (id),
KEY object (object_type,object_id)",

			// Copy of Xero's sales invoices and unused credit notes, kept by Xero_Sync. due is the unused part of a credit note.
			'xero_documents'  => "id varchar(36) NOT NULL,
kind varchar(10) NOT NULL DEFAULT 'invoice',
contact_id varchar(36) NOT NULL DEFAULT '',
contact_name varchar(255) NOT NULL DEFAULT '',
number varchar(255) NOT NULL DEFAULT '',
reference varchar(255) NOT NULL DEFAULT '',
issue_date date DEFAULT NULL,
due_date date DEFAULT NULL,
status varchar(20) NOT NULL DEFAULT '',
currency varchar(3) NOT NULL DEFAULT 'GBP',
net decimal(14,2) NOT NULL DEFAULT 0.00,
tax decimal(14,2) NOT NULL DEFAULT 0.00,
total decimal(14,2) NOT NULL DEFAULT 0.00,
due decimal(14,2) NOT NULL DEFAULT 0.00,
PRIMARY KEY  (id),
KEY contact_id (contact_id),
KEY kind_status (kind,status),
KEY issue_date (issue_date)",

			// Invoices written off in the CRM. Kept apart from xero_documents, which is only a copy.
			'xero_write_offs' => 'invoice_id varchar(36) NOT NULL,
created_at datetime NOT NULL,
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (invoice_id)',

			'email_templates' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(191) NOT NULL,
subject varchar(191) NOT NULL DEFAULT '',
body longtext NOT NULL,
attach_invoices tinyint(1) unsigned NOT NULL DEFAULT 0,
{$audit}
PRIMARY KEY  (id)",

			'lookups'         => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
list_key varchar(40) NOT NULL,
label varchar(100) NOT NULL,
sort_order int(11) NOT NULL DEFAULT 0,
is_active tinyint(1) unsigned NOT NULL DEFAULT 1,
entities varchar(191) NOT NULL DEFAULT '',
{$audit}
PRIMARY KEY  (id),
KEY list_key (list_key,sort_order)",
		);
	}
}
