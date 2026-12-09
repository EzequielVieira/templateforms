<?php

/**
 * Template Forms - plugin para GLPI 11
 *
 * Adiciona um formulário aos modelos de chamado. Cada chamado criado a partir do
 * modelo (inclusive pela recorrência) recebe uma cópia para o técnico responder.
 *
 * @license GPL-3.0-or-later
 */

use Glpi\Plugin\Hooks;
use GlpiPlugin\Templateforms\Photos;
use GlpiPlugin\Templateforms\SolveGuard;
use GlpiPlugin\Templateforms\TemplateForm;
use GlpiPlugin\Templateforms\TicketForm;

define('PLUGIN_TEMPLATEFORMS_VERSION', '1.1.0');
define('PLUGIN_TEMPLATEFORMS_MIN_GLPI', '11.0.0');
define('PLUGIN_TEMPLATEFORMS_MAX_GLPI', '11.0.99');

function plugin_version_templateforms(): array
{
    return [
        'name'         => __('Ticket template forms', 'templateforms'),
        'version'      => PLUGIN_TEMPLATEFORMS_VERSION,
        'author'       => 'Template Forms contributors',
        'license'      => 'GPLv3+',
        'homepage'     => '',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_TEMPLATEFORMS_MIN_GLPI,
                'max' => PLUGIN_TEMPLATEFORMS_MAX_GLPI,
            ],
            'php'  => ['min' => '8.2'],
        ],
    ];
}

function plugin_init_templateforms(): void
{
    global $PLUGIN_HOOKS;

    if (!Plugin::isPluginActive('templateforms')) {
        return;
    }

    Plugin::registerClass(TemplateForm::class, ['addtabon' => [TicketTemplate::class]]);
    Plugin::registerClass(TicketForm::class, ['addtabon' => [Ticket::class]]);

    // Copia o formulário para o chamado recém-criado (a recorrência também passa por aqui).
    $PLUGIN_HOOKS[Hooks::ITEM_ADD]['templateforms'] = [
        Ticket::class => [TicketForm::class, 'onTicketAdded'],
    ];

    // Impede solucionar/fechar com perguntas obrigatórias sem resposta.
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_ADD]['templateforms'] = [
        ITILSolution::class => [SolveGuard::class, 'onSolutionAdd'],
    ];
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_UPDATE]['templateforms'] = [
        Ticket::class => [SolveGuard::class, 'onTicketUpdate'],
    ];
    // Segunda checagem: o status também pode ser definido por regras de negócio.
    // O gancho não existe no GLPI 11.0.6, e citar a constante lá derruba o plugin.
    if (defined(Hooks::class . '::POST_PREPAREUPDATE')) {
        $PLUGIN_HOOKS[Hooks::POST_PREPAREUPDATE]['templateforms'] = [
            Ticket::class => [SolveGuard::class, 'onTicketUpdatePrepared'],
        ];
    }

    $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['templateforms'] = [
        Ticket::class         => [TicketForm::class, 'onTicketPurged'],
        TicketTemplate::class => [TemplateForm::class, 'onTemplatePurged'],
        Document::class       => [Photos::class, 'onDocumentPurged'],
    ];

    // Aviso no painel lateral do chamado.
    $PLUGIN_HOOKS[Hooks::PRE_ITIL_INFO_SECTION]['templateforms'] = [TicketForm::class, 'showPendingNotice'];
}
