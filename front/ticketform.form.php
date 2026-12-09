<?php

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Templateforms\Photos;
use GlpiPlugin\Templateforms\TicketForm;

$form   = new TicketForm();
$ticket = new Ticket();
if (
    !(isset($_POST['save']) || isset($_POST['remove_photo']))
    || !$form->getFromDB((int) ($_POST['id'] ?? 0))
    || !$ticket->getFromDB($form->fields['tickets_id'])
) {
    throw new BadRequestHttpException();
}
if (!TicketForm::canAnswer($ticket)) {
    throw new AccessDeniedHttpException();
}

$error = static fn(string $message) => Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

// O botão de tirar foto fica no mesmo formulário: as respostas digitadas também são gravadas.
$result = $form->saveAnswers(
    is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [],
    is_array($_POST['notes'] ?? null) ? $_POST['notes'] : []
);

$removed = false;
if (isset($_POST['remove_photo'])) {
    // Valor "resposta:documento".
    [$answers_id, $documents_id] = array_map('intval', array_pad(explode(':', (string) $_POST['remove_photo'], 2), 2, 0));
    $photo = null;
    foreach (Photos::forForm($form)[$answers_id] ?? [] as $candidate) {
        if ($candidate['id'] === $documents_id) {
            $photo = $candidate;
        }
    }
    if ($photo === null || !TicketForm::canRemovePhoto($ticket, $photo)) {
        throw new AccessDeniedHttpException();
    }
    $removed = $form->removePhoto($answers_id, $documents_id);
}

// Fotos: um campo de arquivo por pergunta, photos[id da resposta][].
$photos = 0;
$files  = $_FILES['photos'] ?? null;
if (is_array($files) && is_array($files['name'] ?? null)) {
    foreach (array_keys($files['name']) as $answers_id) {
        $entry = [];
        foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $key) {
            $entry[$key] = $files[$key][$answers_id] ?? [];
        }
        try {
            $upload = Photos::fromPhpUpload($entry);
            if ($upload === []) {
                continue;
            }
            if (!TicketForm::canAttach($ticket)) {
                throw new AccessDeniedHttpException();
            }
            $photos += $form->addPhotos((int) $answers_id, $upload);
        } catch (InvalidArgumentException $exception) {
            $error($exception->getMessage());
        }
    }
}

if ($removed) {
    Session::addMessageAfterRedirect(__s('Photo removed from the question.', 'templateforms'));
}
if ($result['saved'] > 0 || $photos > 0) {
    Session::addMessageAfterRedirect(__s('Answers saved.', 'templateforms'));
}
if ($result['invalid'] !== []) {
    $error(sprintf(__('Invalid answers were not saved: %s', 'templateforms'), implode('; ', $result['invalid'])));
}

Html::redirect(TicketForm::getTabUrl((int) $ticket->getID()));
