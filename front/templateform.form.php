<?php

use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Templateforms\TemplateForm;

$template = new TicketTemplate();
$template->check((int) ($_POST['tickettemplates_id'] ?? 0), UPDATE);

if (isset($_POST['update'])) {
    $saved = TemplateForm::saveSettings(
        (int) $template->getID(),
        !empty($_POST['is_active']),
        !empty($_POST['is_blocking'])
    );
    if ($saved) {
        Session::addMessageAfterRedirect(__s('Settings saved.', 'templateforms'));
    }
} elseif (isset($_POST['copy'])) {
    $source = new TicketTemplate();
    $source->check((int) ($_POST['source_id'] ?? 0), READ);
    $copied = TemplateForm::copyQuestions((int) $source->getID(), (int) $template->getID());
    Session::addMessageAfterRedirect(
        htmlescape(sprintf(__('Questions copied: %d', 'templateforms'), $copied)),
        false,
        $copied > 0 ? INFO : WARNING
    );
} else {
    throw new BadRequestHttpException();
}

Html::back();
