<?php

namespace GlpiPlugin\Templateforms;

use ITILSolution;
use Session;
use Ticket;

/**
 * Impede solucionar ou fechar um chamado com perguntas obrigatórias sem resposta.
 *
 * Cobre a criação de solução e a mudança de status, por onde passam a tela, as ações em
 * massa, a API e as tarefas automáticas.
 */
class SolveGuard
{
    public static function onSolutionAdd(ITILSolution $solution): void
    {
        if (!is_array($solution->input) || ($solution->input['itemtype'] ?? '') !== Ticket::class) {
            return;
        }
        $ticket = new Ticket();
        if ($ticket->getFromDB((int) ($solution->input['items_id'] ?? 0)) && self::isBlocked($ticket)) {
            $solution->input = false;
        }
    }

    public static function onTicketUpdate(Ticket $ticket): void
    {
        if (self::isSolving($ticket) && self::isBlocked($ticket)) {
            $ticket->input = false;
        }
    }

    /**
     * Aqui o status veio de uma regra, não do usuário: descarta só a mudança de status.
     */
    public static function onTicketUpdatePrepared(Ticket $ticket): void
    {
        if (self::isSolving($ticket) && self::isBlocked($ticket)) {
            unset($ticket->input['status']);
        }
    }

    private static function isSolving(Ticket $ticket): bool
    {
        return is_array($ticket->input) && in_array(
            (int) ($ticket->input['status'] ?? 0),
            array_merge(Ticket::getSolvedStatusArray(), Ticket::getClosedStatusArray()),
            true
        );
    }

    private static function isBlocked(Ticket $ticket): bool
    {
        // Já solucionado: deixa fechar (aprovação ou fechamento automático).
        if ($ticket->isSolved(true)) {
            return false;
        }
        $form = TicketForm::getForTicket((int) $ticket->getID());
        if ($form === null || !$form->fields['is_blocking']) {
            return false;
        }
        $pending = $form->getPendingMandatory();
        if ($pending === []) {
            return false;
        }

        Session::addMessageAfterRedirect(
            htmlescape(sprintf(
                __('Ticket %1$d cannot be solved. Mandatory form questions without an answer: %2$s', 'templateforms'),
                $ticket->getID(),
                implode('; ', $pending)
            )),
            true,
            ERROR
        );
        return true;
    }
}
