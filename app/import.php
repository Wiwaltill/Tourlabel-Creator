<?php
declare(strict_types=1);

function importPdfCases(Cases $cases, array $rows): int
{
    // Use the same validation, permissions and transaction as the editor.
    // A label cannot replace a stored case or change the installation's design.
    foreach ($rows as $row) {
        if (!is_array($row) || !is_array($row['items'] ?? null)) {
            throw new DomainException('Bitte prüfe die Positionen der ausgewählten Cases.');
        }
    }
    return $cases->import($rows);
}

function importView(PDO $db, array $brand): void {
    $existing = $db->query('SELECT name FROM cases')->fetchAll(PDO::FETCH_COLUMN);
    ?>
    <script type="application/json" id="existing"><?= json_encode($existing, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
    <a class="text-decoration-none" href="index.php"><?= icon('arrow-left') ?> Zurück zu den Cases</a>
    <h1 class="h3 my-4">Cases aus PDF importieren</h1>
    <div class="card card-body mb-4">
        <p>Wähle ein oder mehrere Tourlabel-PDFs mit den Feldern „Owner“, „Case“ und „Contents“. Die App liest die Texte lokal im Browser aus. Scans ohne Textebene können nicht erkannt werden.</p>
        <label class="pdf-drop" id="pdf-drop">
            <span class="fs-4"><?= icon('file-earmark-arrow-up') ?></span>
            <strong>PDFs hier ablegen oder auswählen</strong>
            <span class="text-body-secondary small">Bis zu 25 MB je Datei und insgesamt 500 Cases</span>
            <input id="pdf-files" class="visually-hidden" type="file" multiple accept=".pdf,application/pdf">
        </label>
        <div id="import-status" class="mt-3" role="status" hidden></div>
        <div id="import-warnings" class="alert alert-warning mt-3 mb-0" role="alert" hidden></div>
    </div>
    <form method="post" class="card card-body" id="import-review" hidden data-owner="<?= esc($brand['print_owner']) ?>">
        <?php csrf('import_pdf') ?>
        <h2 class="h5">Erkannte Cases</h2>
        <p class="text-body-secondary">Prüfe die Namen und Positionen. Gleichnamige Cases sind abgewählt. Wenn du sie auswählst, entstehen zusätzliche Kopien.</p>
        <div class="d-flex align-items-center gap-3 flex-wrap mb-2">
            <label class="form-check mb-0">
                <input class="form-check-input" id="select-import" type="checkbox"> Alle auswählen
            </label>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="new-only">Nur neue auswählen</button>
            <span class="text-body-secondary small ms-auto" id="import-count" role="status"></span>
        </div>
        <div id="import-rows"></div>
        <div class="mt-3">
            <label class="form-check">
                <input type="checkbox" class="form-check-input" id="import-owner" checked> Abweichende Owner aus den PDFs übernehmen
            </label>
            <p class="form-text mb-0">Das Drucklogo und der Standard-Owner „<?= esc($brand['print_owner']) ?>“ bleiben erhalten. Die PDF-Dateien werden nicht hochgeladen.</p>
        </div>
        <div id="import-error" class="alert alert-danger mt-3 mb-0" role="alert" hidden></div>
        <div class="d-flex gap-2 flex-wrap align-items-center mt-3">
            <button type="submit" class="btn btn-primary" id="confirm-import"><?= icon('plus-lg') ?> <span>Auswahl importieren</span></button>
            <a href="index.php" class="btn btn-outline-secondary">Abbrechen</a>
        </div>
    </form>
<?php }
