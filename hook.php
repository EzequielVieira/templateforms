<?php

/**
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Templateforms\Answer;
use GlpiPlugin\Templateforms\Question;
use GlpiPlugin\Templateforms\TemplateForm;
use GlpiPlugin\Templateforms\TicketForm;

function plugin_templateforms_install(): bool
{
    global $DB;

    $charset   = DBConnection::getDefaultCharset();
    $collation = DBConnection::getDefaultCollation();
    $sign      = DBConnection::getDefaultPrimaryKeySignOption();
    $engine    = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC";

    // Campos de uma pergunta, iguais no modelo e na cópia que fica no chamado.
    $question_columns = "
        `name` varchar(255) NOT NULL DEFAULT '',
        `description` text,
        `type` varchar(20) NOT NULL DEFAULT 'text',
        `options` text,
        `is_mandatory` tinyint NOT NULL DEFAULT '0',
        `rank` int NOT NULL DEFAULT '0',";

    $tables = [
        TemplateForm::getTable() => "
            `id` int {$sign} NOT NULL AUTO_INCREMENT,
            `tickettemplates_id` int {$sign} NOT NULL DEFAULT '0',
            `is_active` tinyint NOT NULL DEFAULT '1',
            `is_blocking` tinyint NOT NULL DEFAULT '1',
            PRIMARY KEY (`id`),
            UNIQUE KEY `tickettemplates_id` (`tickettemplates_id`)",
        Question::getTable() => "
            `id` int {$sign} NOT NULL AUTO_INCREMENT,
            `tickettemplates_id` int {$sign} NOT NULL DEFAULT '0',
            {$question_columns}
            PRIMARY KEY (`id`),
            KEY `tickettemplates_id` (`tickettemplates_id`)",
        TicketForm::getTable() => "
            `id` int {$sign} NOT NULL AUTO_INCREMENT,
            `tickets_id` int {$sign} NOT NULL DEFAULT '0',
            `is_blocking` tinyint NOT NULL DEFAULT '1',
            PRIMARY KEY (`id`),
            UNIQUE KEY `tickets_id` (`tickets_id`)",
        Answer::getTable() => "
            `id` int {$sign} NOT NULL AUTO_INCREMENT,
            `plugin_templateforms_ticketforms_id` int {$sign} NOT NULL DEFAULT '0',
            {$question_columns}
            `value` text,
            `users_id` int {$sign} NOT NULL DEFAULT '0',
            `date_answer` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `plugin_templateforms_ticketforms_id` (`plugin_templateforms_ticketforms_id`),
            KEY `users_id` (`users_id`)",
    ];

    foreach ($tables as $table => $definition) {
        if (!$DB->tableExists($table)) {
            $DB->doQuery("CREATE TABLE `{$table}` ({$definition}) {$engine}");
        }
    }

    return true;
}

function plugin_templateforms_uninstall(): bool
{
    global $DB;

    foreach ([Answer::class, TicketForm::class, Question::class, TemplateForm::class] as $class) {
        $DB->dropTable($class::getTable(), true);
    }

    return true;
}
