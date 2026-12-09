<?php

namespace GlpiPlugin\Templateforms;

use Document;
use Document_Item;
use InvalidArgumentException;
use Session;
use Ticket;

/**
 * Fotos de uma resposta. Cada foto é um documento comum do GLPI, anexado ao chamado; aqui
 * fica só a ligação com a pergunta. Assim a foto aparece também nos anexos do chamado.
 */
final class Photos
{
    public const TABLE = 'glpi_plugin_templateforms_answers_documents';

    /** Fotos por envio, para não estourar a memória nem o limite do PHP. */
    public const MAX_PER_UPLOAD = 10;

    /**
     * Fotos das respostas de um formulário que continuam anexadas ao chamado.
     *
     * @return array<int, array<int, array{id: int, name: string, filename: string, mime: string, is_image: bool, users_id: int}>> por resposta
     */
    public static function forForm(TicketForm $form): array
    {
        global $DB;

        $rows = $DB->request([
            'SELECT'     => ['p.plugin_templateforms_answers_id AS answers_id', 'p.users_id', 'd.id', 'd.name', 'd.filename', 'd.mime'],
            'FROM'       => self::TABLE . ' AS p',
            'INNER JOIN' => [
                Answer::getTable() . ' AS a' => ['ON' => ['p' => 'plugin_templateforms_answers_id', 'a' => 'id']],
                Document::getTable() . ' AS d' => ['ON' => ['p' => 'documents_id', 'd' => 'id']],
                Document_Item::getTable() . ' AS di' => ['ON' => ['di' => 'documents_id', 'd' => 'id', [
                    'AND' => ['di.itemtype' => Ticket::class, 'di.items_id' => (int) $form->fields['tickets_id']],
                ]]],
            ],
            'WHERE'      => ['a.plugin_templateforms_ticketforms_id' => $form->getID(), 'd.is_deleted' => 0],
            'GROUPBY'    => ['p.id', 'p.plugin_templateforms_answers_id', 'p.users_id', 'd.id', 'd.name', 'd.filename', 'd.mime'],
            'ORDER'      => ['p.id ASC'],
        ]);

        $photos = [];
        foreach ($rows as $row) {
            $photos[(int) $row['answers_id']][] = [
                'id'       => (int) $row['id'],
                'name'     => (string) $row['name'],
                'filename' => (string) $row['filename'],
                'mime'     => (string) $row['mime'],
                'is_image' => str_starts_with((string) $row['mime'], 'image/'),
                'users_id' => (int) $row['users_id'],
            ];
        }
        return $photos;
    }

    /**
     * Anexa ao chamado os arquivos já colocados em GLPI_TMP_DIR e os liga à resposta.
     *
     * @param array<string, mixed>                                 $answer linha da resposta
     * @param array{_filename?: string[], _prefix_filename?: string[]} $upload no formato dos formulários do GLPI
     * @return int quantas fotos foram anexadas
     */
    public static function add(TicketForm $form, array $answer, array $upload): int
    {
        global $DB;

        $ticket = new Ticket();
        if (!$ticket->getFromDB((int) $form->fields['tickets_id'])) {
            return 0;
        }

        $added = 0;
        foreach ($upload['_filename'] ?? [] as $key => $file) {
            $documents_id = (int) (new Document())->add([
                'name'                    => mb_substr(sprintf(__('Form: %s', 'templateforms'), $answer['name']), 0, 255),
                'itemtype'                => Ticket::class,
                'items_id'                => $ticket->getID(),
                'tickets_id'              => $ticket->getID(),
                'entities_id'             => $ticket->getEntityID(),
                'is_recursive'            => 0,
                '_only_if_upload_succeed' => 1,
                '_filename'               => [$file],
                '_prefix_filename'        => [$upload['_prefix_filename'][$key] ?? ''],
            ]);
            if ($documents_id <= 0) {
                continue;
            }
            $DB->insert(self::TABLE, [
                'plugin_templateforms_answers_id' => (int) $answer['id'],
                'documents_id'                    => $documents_id,
                'users_id'                        => (int) Session::getLoginUserID(),
                'date_creation'                   => $_SESSION['glpi_currenttime'],
            ]);
            $added++;
        }

        if ($added > 0) {
            $form->logPhotos($answer, $added, true);
        }
        return $added;
    }

    /**
     * Tira a foto da pergunta e dos anexos do chamado. O documento continua no GLPI,
     * como acontece quando se desvincula um anexo pela tela do chamado.
     *
     * @param array<string, mixed> $answer linha da resposta
     */
    public static function remove(TicketForm $form, array $answer, int $documents_id): bool
    {
        global $DB;

        $link = ['plugin_templateforms_answers_id' => (int) $answer['id'], 'documents_id' => $documents_id];
        if (countElementsInTable(self::TABLE, $link) === 0) {
            return false;
        }
        $DB->delete(self::TABLE, $link);

        $item = new Document_Item();
        if ($item->getFromDBByCrit(['documents_id' => $documents_id, 'itemtype' => Ticket::class, 'items_id' => (int) $form->fields['tickets_id']])) {
            $item->delete(['id' => $item->getID()], true);
        }
        $form->logPhotos($answer, 1, false);
        return true;
    }

    /** @param int[] $answers_ids */
    public static function forget(array $answers_ids): void
    {
        global $DB;

        if ($answers_ids !== []) {
            $DB->delete(self::TABLE, ['plugin_templateforms_answers_id' => $answers_ids]);
        }
    }

    public static function onDocumentPurged(Document $document): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['documents_id' => $document->getID()]);
    }

    /**
     * Recebe os arquivos de um campo `<input type="file" name="x[]">` e os coloca em
     * GLPI_TMP_DIR no formato `_filename` / `_prefix_filename`.
     *
     * @param array<string, mixed> $files entrada de $_FILES (com listas em name, tmp_name...)
     * @return array{_filename?: string[], _prefix_filename?: string[]}
     *
     * @throws InvalidArgumentException com a mensagem para o usuário
     */
    public static function fromPhpUpload(array $files): array
    {
        $names = array_values(array_filter((array) ($files['name'] ?? []), static fn($n): bool => $n !== ''));
        if ($names === []) {
            return [];
        }
        if (count($names) > self::MAX_PER_UPLOAD) {
            throw new InvalidArgumentException(sprintf(__('Send at most %d photos at a time.', 'templateforms'), self::MAX_PER_UPLOAD));
        }

        $checked = [];
        foreach ((array) $files['name'] as $key => $name) {
            if ($name === '') {
                continue;
            }
            $error = (int) ($files['error'][$key] ?? UPLOAD_ERR_NO_FILE);
            $tmp   = (string) ($files['tmp_name'][$key] ?? '');
            $clean = self::cleanName((string) $name);
            if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
                throw new InvalidArgumentException(sprintf(__('The file "%s" did not arrive. Try again.', 'templateforms'), $clean));
            }
            self::checkName($clean);
            $checked[] = [$tmp, $clean];
        }

        $upload = [];
        foreach ($checked as [$tmp, $clean]) {
            $prefix = uniqid('', true);
            if (!move_uploaded_file($tmp, GLPI_TMP_DIR . '/' . $prefix . $clean)) {
                throw new InvalidArgumentException(sprintf(__('The file "%s" did not arrive. Try again.', 'templateforms'), $clean));
            }
            $upload['_filename'][]        = $prefix . $clean;
            $upload['_prefix_filename'][] = $prefix;
        }
        return $upload;
    }

    public static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = trim((string) preg_replace('/[^\p{L}\p{N}._ ()-]+/u', '_', $name), '. ');
        return mb_substr($name, -120);
    }

    /**
     * Só imagens, e só as extensões que o GLPI aceita como documento.
     *
     * @throws InvalidArgumentException
     */
    public static function checkName(string $name): void
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (
            !in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'bmp'], true)
            || Document::isValidDoc($name) === ''
            || (GLPI_DISALLOWED_UPLOADS_PATTERN !== '' && preg_match(GLPI_DISALLOWED_UPLOADS_PATTERN, $name) === 1)
        ) {
            throw new InvalidArgumentException(sprintf(__('Only photos are accepted here: "%s".', 'templateforms'), $name));
        }
    }
}
