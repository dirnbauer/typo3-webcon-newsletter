#
# uid, pid, crdate, tstamp and deleted come from TCA. Moments are Unix timestamps (0 = not set), which
# are the same in every time zone; issue_date is a day.
#
CREATE TABLE tx_webconnewsletter_issue (
	site_identifier varchar(255) DEFAULT '' NOT NULL,
	title varchar(255) DEFAULT '' NOT NULL,
	occasion varchar(255) DEFAULT '' NOT NULL,
	sys_language_uid int(11) DEFAULT '0' NOT NULL,
	issue_date date DEFAULT NULL,
	send_at bigint(20) DEFAULT '0' NOT NULL,
	subject varchar(255) DEFAULT '' NOT NULL,
	preheader varchar(255) DEFAULT '' NOT NULL,
	intro text,
	sources json DEFAULT NULL,
	list_ids json DEFAULT NULL,
	segment_ids json DEFAULT NULL,
	exclusion_list_ids json DEFAULT NULL,
	sender_id int(11) DEFAULT '0' NOT NULL,
	reply_to varchar(255) DEFAULT '' NOT NULL,
	consent_confirmed_by int(11) DEFAULT '0' NOT NULL,
	consent_confirmed_at bigint(20) DEFAULT '0' NOT NULL,
	preset varchar(32) DEFAULT '' NOT NULL,
	state varchar(20) DEFAULT 'draft' NOT NULL,
	transport varchar(20) DEFAULT '' NOT NULL,
	handover_uuid varchar(36) DEFAULT '' NOT NULL,
	brevo_campaign_id int(11) DEFAULT '0' NOT NULL,
	html_snapshot mediumtext,
	text_snapshot mediumtext,
	content_hash varchar(64) DEFAULT '' NOT NULL,
	html_bytes int(11) DEFAULT '0' NOT NULL,
	approved_by int(11) DEFAULT '0' NOT NULL,
	approved_at bigint(20) DEFAULT '0' NOT NULL,
	edited_by int(11) DEFAULT '0' NOT NULL,
	edited_at bigint(20) DEFAULT '0' NOT NULL,
	test_sent_at bigint(20) DEFAULT '0' NOT NULL,
	handed_over_at bigint(20) DEFAULT '0' NOT NULL,
	sent_at bigint(20) DEFAULT '0' NOT NULL,
	last_error text,
	statistics json DEFAULT NULL,
	statistics_read_at bigint(20) DEFAULT '0' NOT NULL,
	cruser_id int(11) DEFAULT '0' NOT NULL,

	KEY site_state (site_identifier(100),state),
	KEY state (state)
);

CREATE TABLE tx_webconnewsletter_item (
	issue int(11) DEFAULT '0' NOT NULL,
	sorting int(11) DEFAULT '0' NOT NULL,
	source varchar(64) DEFAULT '' NOT NULL,
	record_table varchar(255) DEFAULT '' NOT NULL,
	record_uid int(11) DEFAULT '0' NOT NULL,
	origin varchar(64) DEFAULT '' NOT NULL,
	title varchar(255) DEFAULT '' NOT NULL,
	text text,
	text_source varchar(20) DEFAULT '' NOT NULL,
	ai_draft text,
	ai_state varchar(12) DEFAULT 'none' NOT NULL,
	ai_model varchar(255) DEFAULT '' NOT NULL,
	ai_generated_at bigint(20) DEFAULT '0' NOT NULL,
	ai_accepted_by int(11) DEFAULT '0' NOT NULL,
	ai_accepted_at bigint(20) DEFAULT '0' NOT NULL,
	show_image smallint(5) unsigned DEFAULT '0' NOT NULL,
	image_file int(11) DEFAULT '0' NOT NULL,
	ai_image_file int(11) DEFAULT '0' NOT NULL,
	ai_image_alt varchar(255) DEFAULT '' NOT NULL,
	url varchar(2048) DEFAULT '' NOT NULL,
	record_date bigint(20) DEFAULT '0' NOT NULL,
	excluded smallint(5) unsigned DEFAULT '0' NOT NULL,

	KEY issue (issue,sorting),
	KEY record (record_table(64),record_uid)
);

CREATE TABLE tx_webconnewsletter_log (
	issue int(11) DEFAULT '0' NOT NULL,
	be_user int(11) DEFAULT '0' NOT NULL,
	action varchar(32) DEFAULT '' NOT NULL,
	detail json DEFAULT NULL,

	KEY issue (issue,uid)
);

CREATE TABLE tx_webconnewsletter_consent (
	site_identifier varchar(255) DEFAULT '' NOT NULL,
	email varchar(255) DEFAULT '' NOT NULL,
	list_ids json DEFAULT NULL,
	source varchar(32) DEFAULT '' NOT NULL,
	source_reference varchar(255) DEFAULT '' NOT NULL,
	page_uid int(11) DEFAULT '0' NOT NULL,
	sys_language_uid int(11) DEFAULT '0' NOT NULL,
	fe_user int(11) DEFAULT '0' NOT NULL,
	consent_text text,
	consent_text_hash varchar(64) DEFAULT '' NOT NULL,
	attributes json DEFAULT NULL,
	tracking_consent varchar(12) DEFAULT 'not_asked' NOT NULL,
	ip_address varchar(45) DEFAULT '' NOT NULL,
	requested_at bigint(20) DEFAULT '0' NOT NULL,
	confirm_token_hash varchar(64) DEFAULT '' NOT NULL,
	confirmed_at bigint(20) DEFAULT '0' NOT NULL,
	verified_at bigint(20) DEFAULT '0' NOT NULL,
	withdrawn_at bigint(20) DEFAULT '0' NOT NULL,
	withdrawal_source varchar(20) DEFAULT '' NOT NULL,
	state varchar(20) DEFAULT 'requested' NOT NULL,
	delivery varchar(12) DEFAULT '' NOT NULL,
	attempts int(11) DEFAULT '0' NOT NULL,
	next_attempt_at bigint(20) DEFAULT '0' NOT NULL,
	error_code varchar(12) DEFAULT '' NOT NULL,

	KEY address (site_identifier(64),email(191)),
	KEY queue (delivery,next_attempt_at),
	KEY frontend_user (fe_user)
);

CREATE TABLE fe_users (
	tx_webconnewsletter_subscribe smallint(5) unsigned DEFAULT '0' NOT NULL,
	tx_webconnewsletter_proven varchar(64) DEFAULT '' NOT NULL
);
