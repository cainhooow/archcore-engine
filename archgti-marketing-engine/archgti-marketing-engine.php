<?php
/**
 * Plugin Name: ArchGTi Marketing Engine
 * Description: Contatos, consentimento, supressão, fila de envio e descadastro próprios, com migração do Mail Mint.
 * Version: 0.16.1
 * Author: Cainhooow
 * Text Domain: archgti-marketing-engine
 */

defined('ABSPATH') || exit;

define('AGME_VERSION', '0.16.1');
define('AGME_DB', '9');

require __DIR__ . '/includes/brand.php';
require __DIR__ . '/includes/contacts.php';
require __DIR__ . '/includes/consent.php';
require __DIR__ . '/includes/privacy.php';
require __DIR__ . '/includes/migrate-mint.php';
require __DIR__ . '/includes/mint-archive.php';
require __DIR__ . '/includes/transport.php';
require __DIR__ . '/includes/template.php';
require __DIR__ . '/includes/templates.php';
require __DIR__ . '/includes/library.php';
require __DIR__ . '/includes/campaigns.php';
require __DIR__ . '/includes/queue.php';
require __DIR__ . '/includes/optin.php';
require __DIR__ . '/includes/preferences.php';
require __DIR__ . '/includes/mint-links.php';
require __DIR__ . '/includes/cutover.php';
require __DIR__ . '/includes/feedback.php';
require __DIR__ . '/includes/indicators.php';
require __DIR__ . '/includes/panel.php';
require __DIR__ . '/includes/editor.php';
require __DIR__ . '/includes/deliverability.php';
require __DIR__ . '/includes/components.php';
require __DIR__ . '/includes/rules.php';
require __DIR__ . '/includes/engine.php';
require __DIR__ . '/includes/segments.php';
require __DIR__ . '/includes/orders.php';
require __DIR__ . '/includes/delivery.php';
require __DIR__ . '/includes/wishlist.php';
require __DIR__ . '/includes/forms.php';
require __DIR__ . '/includes/forms-replace.php';
require __DIR__ . '/includes/forms-places.php';
require __DIR__ . '/includes/workflows.php';
require __DIR__ . '/includes/runtime.php';
require __DIR__ . '/includes/triggers.php';
require __DIR__ . '/includes/recipes.php';
require __DIR__ . '/includes/automation-api.php';
require __DIR__ . '/includes/simulate.php';
require __DIR__ . '/includes/explain.php';

register_activation_hook(__FILE__, 'agme_install');

function agme_table($name)
{
    global $wpdb;
    return $wpdb->prefix . 'agme_' . $name;
}

function agme_install()
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $c = $wpdb->get_charset_collate();
    dbDelta('CREATE TABLE ' . agme_table('contacts') . " (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        email varchar(190) NOT NULL,
        first_name varchar(100) NOT NULL DEFAULT '',
        last_name varchar(100) NOT NULL DEFAULT '',
        wp_user_id bigint unsigned NOT NULL DEFAULT 0,
        source varchar(100) NOT NULL DEFAULT '',
        review_required tinyint NOT NULL DEFAULT 0,
        token_salt varchar(32) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY email (email),
        KEY wp_user (wp_user_id)
    ) $c;");
    dbDelta('CREATE TABLE ' . agme_table('consents') . " (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        contact_id bigint unsigned NOT NULL,
        purpose varchar(40) NOT NULL,
        action varchar(10) NOT NULL,
        source varchar(100) NOT NULL,
        evidence text NOT NULL,
        occurred_at datetime NOT NULL,
        recorded_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY contact (contact_id,purpose,occurred_at)
    ) $c;");
    dbDelta('CREATE TABLE ' . agme_table('suppressions') . " (
        email_hash char(64) NOT NULL,
        reason varchar(20) NOT NULL,
        source varchar(100) NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (email_hash,reason)
    ) $c;");
    dbDelta('CREATE TABLE ' . agme_table('groups') . " (
        contact_id bigint unsigned NOT NULL,
        type varchar(10) NOT NULL,
        name varchar(150) NOT NULL,
        PRIMARY KEY  (contact_id,type,name),
        KEY name (type,name)
    ) $c;");
    dbDelta('CREATE TABLE ' . agme_table('messages') . " (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        idempotency_key varchar(120) NOT NULL,
        contact_id bigint unsigned NOT NULL,
        campaign varchar(100) NOT NULL DEFAULT '',
        purpose varchar(20) NOT NULL,
        subject varchar(190) NOT NULL,
        content longtext NOT NULL,
        status varchar(20) NOT NULL,
        attempts tinyint unsigned NOT NULL DEFAULT 0,
        next_attempt_at datetime NOT NULL,
        attempted_at datetime NULL,
        transport varchar(20) NOT NULL DEFAULT '',
        provider_id varchar(190) NOT NULL DEFAULT '',
        detail varchar(250) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        feedback varchar(12) NOT NULL DEFAULT '',
        feedback_at datetime NULL,
        unsubscribed_at datetime NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY idem (idempotency_key),
        KEY provider (provider_id),
        KEY due (status,next_attempt_at),
        KEY contact (contact_id)
    ) $c;");
    dbDelta('CREATE TABLE ' . agme_table('templates') . " (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        kind varchar(10) NOT NULL DEFAULT 'email',
        name varchar(150) NOT NULL,
        slug varchar(60) NOT NULL DEFAULT '',
        doc longtext NOT NULL,
        compiled longtext NOT NULL,
        version int unsigned NOT NULL DEFAULT 1,
        updated_by bigint unsigned NOT NULL DEFAULT 0,
        deleted tinyint NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY kind (kind,deleted,updated_at)
    ) $c;");
    dbDelta('CREATE TABLE ' . agme_table('revisions') . " (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        template_id bigint unsigned NOT NULL,
        version int unsigned NOT NULL,
        name varchar(150) NOT NULL,
        doc longtext NOT NULL,
        type varchar(10) NOT NULL,
        user_id bigint unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY template (template_id,id)
    ) $c;");
    dbDelta('CREATE TABLE ' . agme_table('campaigns') . " (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        name varchar(150) NOT NULL,
        template_id bigint unsigned NOT NULL,
        subject varchar(190) NOT NULL DEFAULT '',
        preheader varchar(150) NOT NULL DEFAULT '',
        audience text NOT NULL,
        status varchar(12) NOT NULL,
        scheduled_at datetime NULL,
        doc longtext NOT NULL,
        cursor_id bigint unsigned NOT NULL DEFAULT 0,
        live tinyint NOT NULL DEFAULT 0,
        audit longtext NOT NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY status (status)
    ) $c;");
    $t = static function ($name, $columns) use ($c) { dbDelta('CREATE TABLE ' . agme_table($name) . " (\n$columns\n) $c;"); };
    $id = 'id bigint unsigned NOT NULL AUTO_INCREMENT,';
    $t('workflows', "$id\nname varchar(150) NOT NULL,\nslug varchar(60) NOT NULL DEFAULT '',\nevent varchar(30) NOT NULL DEFAULT '',\nstatus varchar(10) NOT NULL,\ndraft longtext NOT NULL,\nversion int unsigned NOT NULL DEFAULT 1,\npublished_revision bigint unsigned NOT NULL DEFAULT 0,\nlive tinyint NOT NULL DEFAULT 0,\ndeleted tinyint NOT NULL DEFAULT 0,\ncreated_at datetime NOT NULL,\nupdated_at datetime NOT NULL,\nPRIMARY KEY  (id),\nKEY event (status,event)");
    $t('workflow_revisions', "$id\nworkflow_id bigint unsigned NOT NULL,\nnumber int unsigned NOT NULL,\ndefinition longtext NOT NULL,\ntype varchar(10) NOT NULL,\nuser_id bigint unsigned NOT NULL DEFAULT 0,\ncreated_at datetime NOT NULL,\nPRIMARY KEY  (id),\nKEY workflow (workflow_id,id)");
    $t('executions', "$id\nworkflow_id bigint unsigned NOT NULL,\nrevision_id bigint unsigned NOT NULL,\ncontact_id bigint unsigned NOT NULL,\nevent_key varchar(120) NOT NULL,\nstatus varchar(10) NOT NULL,\nnode varchar(16) NOT NULL,\ncontext text NOT NULL,\nattempts tinyint unsigned NOT NULL DEFAULT 0,\nsteps smallint unsigned NOT NULL DEFAULT 0,\nrun_at datetime NOT NULL,\nclaim varchar(32) NOT NULL DEFAULT '',\nclaimed_at datetime NULL,\ndetail varchar(190) NOT NULL DEFAULT '',\ncreated_at datetime NOT NULL,\nupdated_at datetime NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY once (workflow_id,contact_id,event_key),\nKEY due (status,run_at),\nKEY contact (contact_id)");
    $t('execution_log', "$id\nexecution_id bigint unsigned NOT NULL,\nnode varchar(16) NOT NULL DEFAULT '',\ntype varchar(12) NOT NULL,\nresult varchar(190) NOT NULL,\ncreated_at datetime NOT NULL,\nPRIMARY KEY  (id),\nKEY execution (execution_id,id)");
    $t('segments', "$id\nname varchar(100) NOT NULL,\nrules text NOT NULL,\nupdated_at datetime NOT NULL,\nPRIMARY KEY  (id)");
    $t('orders', "order_id bigint unsigned NOT NULL,\nemail varchar(190) NOT NULL,\ntotal decimal(12,2) NOT NULL,\npaid_at datetime NOT NULL,\nPRIMARY KEY  (order_id),\nKEY email (email,paid_at)");
    $t('order_items', "order_id bigint unsigned NOT NULL,\nproduct_id bigint unsigned NOT NULL,\nvariation_id bigint unsigned NOT NULL DEFAULT 0,\nPRIMARY KEY  (order_id,product_id,variation_id),\nKEY product (product_id)");
    $t('scenarios', "$id\nname varchar(100) NOT NULL,\ndata longtext NOT NULL,\nupdated_at datetime NOT NULL,\nPRIMARY KEY  (id)");
    $t('archive', "$id\nsource_table varchar(60) NOT NULL,\nsource_id bigint unsigned NOT NULL,\ncontact_id bigint unsigned NOT NULL DEFAULT 0,\ntarget_id bigint unsigned NOT NULL DEFAULT 0,\ndata longtext NOT NULL,\nsha256 char(64) NOT NULL,\nimported_at datetime NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY origin (source_table,source_id),\nKEY contact (contact_id)");
    // Chave própria: trocar os salts do WordPress não pode "esquecer" quem pediu para não receber.
    add_option('agme_key', wp_generate_password(64, true, true), '', false);
    update_option('agme_db', AGME_DB, true);
}

add_action('init', static function () {
    if (AGME_DB !== get_option('agme_db')) agme_install();
}, 5);
