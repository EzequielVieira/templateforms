<?php

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Templateforms\TicketForm;

$form   = new TicketForm();
$ticket = new Ticket();
if (
    !isset($_POST['save'])
    || !is_array($_POST['answers'] ?? null)
    || !$form->getFromDB((int) ($_POST['id'] ?? 0))
    || !$ticket->getFromDB($form->fields['tickets_id'])
) {
    throw new BadRequestHttpException();
}
if (!TicketForm::canAnswer($ticket)) {
    throw new AccessDeniedHttpException();
}

$result = $form->saveAnswers($_POST['answers']);
if ($result['saved'] > 0) {
    Session::addMessageAfterRedirect(__s('Answers saved.', 'templateforms'));
}
if ($result['invalid'] !== []) {
    Session::addMessageAfterRedirect(
        htmlescape(sprintf(__('Invalid answers were not saved: %s', 'templateforms'), implode('; ', $result['invalid']))),
        false,
        ERROR
    );
}

Html::redirect(TicketForm::getTabUrl((int) $ticket->getID()));
