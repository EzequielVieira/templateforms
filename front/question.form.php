<?php

use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Templateforms\Question;

Session::checkRight(TicketTemplate::$rightname, UPDATE);

$question = new Question();
$input    = array_intersect_key($_POST, array_flip([
    'id', 'tickettemplates_id', 'name', 'description', 'type', '_options_text', 'is_mandatory',
    'unit', 'min_value', 'max_value', 'alert_value', 'allow_note', 'photos',
]));

if (isset($_POST['add'])) {
    unset($input['id']);
    $question->check(-1, CREATE, $input);
    $question->add($input);
} elseif (isset($_POST['update'])) {
    $question->check((int) ($_POST['id'] ?? 0), UPDATE);
    $question->update($input);
} elseif (isset($_POST['purge'])) {
    $question->check((int) ($_POST['id'] ?? 0), PURGE);
    $question->delete(['id' => $question->getID()], true);
} elseif (in_array($_POST['move'] ?? '', ['up', 'down'], true)) {
    $question->check((int) ($_POST['id'] ?? 0), UPDATE);
    $question->move($_POST['move']);
} else {
    throw new BadRequestHttpException();
}

Html::back();
