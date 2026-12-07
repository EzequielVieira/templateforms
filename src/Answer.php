<?php

namespace GlpiPlugin\Templateforms;

use CommonDBChild;

/**
 * Cópia de uma pergunta dentro do chamado, com a resposta do técnico.
 */
class Answer extends CommonDBChild
{
    public static $itemtype        = TicketForm::class;
    public static $items_id        = 'plugin_templateforms_ticketforms_id';
    public static $logs_for_parent = false; // o histórico vai para o chamado, em TicketForm::saveAnswers()

    public static function getTypeName($nb = 0)
    {
        return _n('Answer', 'Answers', $nb, 'templateforms');
    }
}
