<?php

/**
 * @license GPL-3.0-or-later
 */

use Glpi\Cache\CacheManager;
use Glpi\Kernel\Kernel;
use GlpiPlugin\Templateforms\Answer;
use GlpiPlugin\Templateforms\Photos;
use GlpiPlugin\Templateforms\Question;
use GlpiPlugin\Templateforms\TemplateForm;
use GlpiPlugin\Templateforms\TicketForm;

/**
 * Instala e também atualiza: cria o que falta, sem apagar nada.
 */
function plugin_templateforms_install(): bool
{
    global $DB;

    $charset   = DBConnection::getDefaultCharset();
    $collation = DBConnection::getDefaultCollation();
    $sign      = DBConnection::getDefaultPrimaryKeySignOption();
    $engine    = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC";

    // Campos de uma pergunta, iguais no modelo e na cópia que fica no chamado.
    $question_fields = [
        'name'         => "varchar(255) NOT NULL DEFAULT ''",
        'description'  => 'text',
        'type'         => "varchar(20) NOT NULL DEFAULT 'text'",
        'options'      => 'text',
        'is_mandatory' => "tinyint NOT NULL DEFAULT '0'",
        'rank'         => "int NOT NULL DEFAULT '0'",
        // 1.1.0
        'unit'         => "varchar(20) NOT NULL DEFAULT ''",
        'min_value'    => 'decimal(20,4) DEFAULT NULL',
        'max_value'    => 'decimal(20,4) DEFAULT NULL',
        'alert_value'  => "varchar(10) NOT NULL DEFAULT ''",
        'allow_note'   => "tinyint NOT NULL DEFAULT '1'",
        'photos'       => "tinyint NOT NULL DEFAULT '1'",
    ];
    $answer_fields = [
        'value'       => 'text',
        'users_id'    => "int {$sign} NOT NULL DEFAULT '0'",
        'date_answer' => 'timestamp NULL DEFAULT NULL',
        // 1.1.0
        'note'        => 'text',
    ];

    $tables = [
        TemplateForm::getTable() => [
            'fields' => [
                'tickettemplates_id' => "int {$sign} NOT NULL DEFAULT '0'",
                'is_active'          => "tinyint NOT NULL DEFAULT '1'",
                'is_blocking'        => "tinyint NOT NULL DEFAULT '1'",
            ],
            'keys'   => 'UNIQUE KEY `tickettemplates_id` (`tickettemplates_id`)',
        ],
        Question::getTable() => [
            'fields' => ['tickettemplates_id' => "int {$sign} NOT NULL DEFAULT '0'"] + $question_fields,
            'keys'   => 'KEY `tickettemplates_id` (`tickettemplates_id`)',
        ],
        TicketForm::getTable() => [
            'fields' => [
                'tickets_id'  => "int {$sign} NOT NULL DEFAULT '0'",
                'is_blocking' => "tinyint NOT NULL DEFAULT '1'",
            ],
            'keys'   => 'UNIQUE KEY `tickets_id` (`tickets_id`)',
        ],
        Answer::getTable() => [
            'fields' => ['plugin_templateforms_ticketforms_id' => "int {$sign} NOT NULL DEFAULT '0'"] + $question_fields + $answer_fields,
            'keys'   => 'KEY `plugin_templateforms_ticketforms_id` (`plugin_templateforms_ticketforms_id`), KEY `users_id` (`users_id`)',
        ],
        Photos::TABLE => [
            'fields' => [
                'plugin_templateforms_answers_id' => "int {$sign} NOT NULL DEFAULT '0'",
                'documents_id'                    => "int {$sign} NOT NULL DEFAULT '0'",
                'users_id'                        => "int {$sign} NOT NULL DEFAULT '0'",
                'date_creation'                   => 'timestamp NULL DEFAULT NULL',
            ],
            'keys'   => 'UNIQUE KEY `unicity` (`plugin_templateforms_answers_id`, `documents_id`), KEY `documents_id` (`documents_id`)',
        ],
    ];

    foreach ($tables as $table => $definition) {
        if (!$DB->tableExists($table)) {
            $columns = '';
            foreach ($definition['fields'] as $name => $type) {
                $columns .= "`{$name}` {$type}, ";
            }
            $DB->doQuery("CREATE TABLE `{$table}` (`id` int {$sign} NOT NULL AUTO_INCREMENT, {$columns}PRIMARY KEY (`id`), {$definition['keys']}) {$engine}");
            continue;
        }
        // Atualização: acrescenta as colunas das versões novas.
        foreach ($definition['fields'] as $name => $type) {
            if (!$DB->fieldExists($table, $name, false)) {
                $DB->doQuery("ALTER TABLE `{$table}` ADD `{$name}` {$type}");
            }
        }
    }

    plugin_templateforms_reset_templates();
    return true;
}

/**
 * Descarta as telas compiladas. O GLPI 11.0.6 não faz isso ao atualizar um plugin
 * (versões mais novas fazem), e as telas antigas continuariam aparecendo.
 */
function plugin_templateforms_reset_templates(): void
{
    $manager = new CacheManager();
    if (method_exists($manager, 'resetCompiledTemplates')) {
        $manager->resetCompiledTemplates();
        return;
    }
    $dir = Kernel::getCacheRootDir() . '/templates';
    foreach (glob($dir . '/*/*.php') ?: [] as $file) {
        @unlink($file);
    }
    foreach (glob($dir . '/*', GLOB_ONLYDIR) ?: [] as $folder) {
        @rmdir($folder);
    }
}

function plugin_templateforms_uninstall(): bool
{
    global $DB;

    $DB->dropTable(Photos::TABLE, true);
    foreach ([Answer::class, TicketForm::class, Question::class, TemplateForm::class] as $class) {
        $DB->dropTable($class::getTable(), true);
    }

    return true;
}
