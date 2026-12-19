<?php
declare(strict_types=1);

function editorView(array $cases, array $brand, bool $archived, bool $admin, array $catalog, array $profiles): void {
    $data = ['cases' => $cases, 'owner' => $brand['print_owner'], 'logo' => imageUrl($brand['print_logo']),
        'archive' => $archived, 'selected' => (int)value($_GET, 'case'), 'catalog' => $catalog, 'profiles' => $profiles];
    ?>
    <script type="application/json" id="library"><?= json_encode($data, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
    <noscript><div class="alert alert-warning">Für die Vorschau, Bearbeitung und den PDF-Export benötigst du JavaScript.</div></noscript>
    <div class="d-flex flex-wrap gap-3 justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0"><?= $archived ? 'Archiv' : 'Cases' ?> <span class="fs-6 fw-normal text-body-secondary" id="total"></span></h1>
        <div class="d-flex gap-2 flex-wrap">
            <?php if (!$archived && $admin): ?><a href="index.php?page=import" class="btn btn-outline-secondary"><?= icon('file-earmark-arrow-up') ?> PDF importieren</a><?php endif ?>
            <button type="button" class="btn btn-outline-secondary" id="export" disabled><?= icon('file-earmark-pdf') ?> <span>PDF exportieren</span></button>
            <?php if (!$archived): ?><button type="button" class="btn btn-primary" id="new"><?= icon('plus-lg') ?> Neues Case</button><?php endif ?>
        </div>
    </div>
    <div class="alert alert-success" id="notice" role="status" hidden></div>
    <div class="alert alert-warning" id="export-warning" role="alert" hidden></div>
    <div class="row g-4 align-items-start">
        <section class="col-lg-5" aria-label="Case-Liste">
            <div class="card library">
                <div class="p-3 pb-2">
                    <div class="input-group">
                        <span class="input-group-text"><?= icon('search') ?></span>
                        <input type="search" class="form-control" id="search" aria-label="Cases durchsuchen" placeholder="Case oder Inhalt suchen">
                    </div>
                    <div class="list-filters d-flex flex-wrap gap-2 mt-2">
                        <select id="owner-filter" class="form-select form-select-sm" aria-label="Owner filtern" title="Owner filtern">
                            <option value="">Alle Owner</option>
                        </select>
                        <select id="filter" class="form-select form-select-sm" aria-label="Kategorie filtern" title="Kategorie filtern" hidden></select>
                    </div>
                    <div class="list-filters d-flex flex-wrap gap-2 mt-2">
                        <select id="sort" class="form-select form-select-sm" aria-label="Cases sortieren" title="Cases sortieren">
                            <option value="newest" selected>Zuletzt hinzugefügt</option>
                            <option value="oldest">Zuerst hinzugefügt</option>
                            <option value="name">Name A–Z</option>
                            <option value="name-desc">Name Z–A</option>
                        </select>
                        <select id="print-filter" class="form-select form-select-sm" aria-label="Druckstatus filtern" title="Druckstatus filtern">
                            <option value="">Alle Druckstatus</option>
                            <option value="unprinted">Offen</option>
                            <option value="printed">Gedruckt</option>
                        </select>
                    </div>
                    <div id="selection" class="d-flex flex-wrap gap-2 align-items-center justify-content-between small pt-3 pb-1">
                        <label class="form-check mb-0"><input type="checkbox" class="form-check-input" id="all"> Alle auswählen</label>
                        <span class="text-body-secondary" id="counter" role="status"></span>
                        <button class="btn btn-sm btn-link p-0" id="clear" hidden>Auswahl aufheben</button>
                    </div>
                    <div id="bulk-actions" class="pt-2 pb-1" hidden>
                        <div class="d-flex flex-wrap gap-2">
                            <?php if ($archived): ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bulk="restore"><?= icon('arrow-counterclockwise') ?> Wiederherstellen</button>
                                <button type="button" class="btn btn-sm btn-outline-danger" data-bulk="delete"><?= icon('trash3') ?> Endgültig löschen</button>
                            <?php else: ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bulk="printed"><?= icon('printer') ?> Als gedruckt markieren</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bulk="unprinted"><?= icon('arrow-counterclockwise') ?> Als offen markieren</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bulk="archive"><?= icon('archive') ?> Auswahl archivieren</button>
                            <?php endif ?>
                        </div>
                        <div class="small text-body-secondary mt-2" id="bulk-hidden" hidden></div>
                        <div class="small text-body-secondary mt-2" id="bulk-permissions" hidden>
                            <?= $archived ? 'Du kannst nur eigene Cases wiederherstellen oder löschen.' : 'Du kannst nur eigene Cases archivieren.' ?>
                            <button type="button" class="btn btn-link btn-sm p-0 align-baseline" id="keep-own">Nur eigene in der Auswahl behalten</button>
                        </div>
                        <div class="small text-body-secondary mt-2" id="bulk-readonly" hidden>Für den Druckstatus brauchst du Bearbeitungsrechte für die betroffenen Cases.</div>
                        <div class="small text-body-secondary mt-2" id="bulk-unsaved" hidden>Bitte speichere oder verwirf zuerst die Änderungen am markierten Case.</div>
                    </div>
                </div>
                <div id="rows" class="list-group list-group-flush"></div>
                <div id="empty" class="border-top p-4 text-center" hidden>
                    <div class="text-body-secondary fs-2 mb-2"><?= icon($archived ? 'archive' : 'box-seam') ?></div>
                    <h2 class="h5"><?= $archived ? 'Das Archiv ist leer' : 'Noch keine Cases' ?></h2>
                    <?php if (!$archived): ?>
                        <p class="mb-1">Gib deinem ersten Case einen Namen und trage den Inhalt ein.</p>
                        <?php if ($admin): ?><a href="index.php?page=import" class="btn btn-link"><?= icon('file-earmark-arrow-up') ?> PDF importieren</a><?php endif ?>
                    <?php endif ?>
                </div>
                <div id="no-results" class="border-top p-4 text-center" hidden>
                    <p class="mb-1">Keine passenden Cases gefunden.</p><button class="btn btn-link" id="reset">Filter zurücksetzen</button>
                </div>
            </div>
        </section>
        <section class="col-lg-7" id="editor" aria-label="Case und Vorschau">
            <div class="card card-body">
                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
                    <h2 class="h5 mb-0" id="heading">Neues Case</h2>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <label class="form-check form-switch mb-0 small me-1" id="print-toggle" hidden>
                            <input class="form-check-input" type="checkbox" role="switch" id="printed"> Gedruckt
                        </label>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="single"><?= icon('file-earmark-pdf') ?> Einzel-PDF</button>
                        <div class="dropdown" id="menu" hidden>
                            <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="dropdown" aria-label="Weitere Aktionen" title="Weitere Aktionen"><?= icon('three-dots') ?></button>
                            <div class="dropdown-menu dropdown-menu-end">
                                <?php if (!$archived): ?>
                                    <button class="dropdown-item" id="duplicate"><?= icon('copy') ?> Duplizieren</button>
                                    <a class="dropdown-item" href="#" id="share"><?= icon('people') ?> Freigaben</a>
                                    <button class="dropdown-item" id="archive"><?= icon('archive') ?> Archivieren</button>
                                <?php else: ?>
                                    <button class="dropdown-item" id="restore"><?= icon('arrow-counterclockwise') ?> Wiederherstellen</button>
                                    <button class="dropdown-item text-danger" id="delete"><?= icon('trash3') ?> Endgültig löschen</button>
                                <?php endif ?>
                            </div>
                        </div>
                    </div>
                </div>
                <form id="case-form" method="post">
                    <?php csrf('save') ?>
                    <input type="hidden" name="id"><input type="hidden" name="version">
                    <fieldset>
                        <div class="row g-3">
                            <label class="col-sm-7">Case-Name<input class="form-control" required name="name" maxlength="120" placeholder="z. B. Digitalpult" autocomplete="off"></label>
                            <div class="col-sm-5">
                                <label for="category">Kategorie <span class="text-body-secondary small">(optional)</span></label>
                                <div id="category-field" class="position-relative">
                                    <input class="form-control" id="category" name="category" maxlength="80" placeholder="z. B. Ton" autocomplete="off"
                                        role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="categories">
                                    <div id="categories" class="template-suggestions dropdown-menu shadow-sm" role="listbox" aria-label="Gespeicherte Kategorien" hidden></div>
                                </div>
                            </div>
                        </div>
                        <div class="mt-3">
                            <label for="owner-choice">Owner</label>
                            <div class="d-flex align-items-center gap-2">
                                <img id="owner-logo" class="object-fit-contain bg-white border rounded p-1" width="64" height="38" alt="" hidden>
                                <select class="form-select" id="owner-choice">
                                    <option value="">Standard · <?= esc($brand['print_owner']) ?></option>
                                    <optgroup label="Owner-Profile" id="owner-profiles"></optgroup>
                                    <option value="manual">Name manuell eingeben</option>
                                </select>
                                <?php if ($admin && !$archived): ?>
                                    <button type="button" class="btn btn-outline-secondary text-nowrap" data-bs-toggle="modal" data-bs-target="#owner-dialog" aria-label="Owner-Profil anlegen" title="Owner-Profil anlegen"><?= icon('plus-lg') ?> Neu</button>
                                <?php endif ?>
                            </div>
                            <div id="manual-owner" class="mt-2" hidden>
                                <label class="d-block">Abweichender Owner<input class="form-control" name="owner" maxlength="120" placeholder="<?= esc($brand['print_owner']) ?>"></label>
                                <div class="form-text">Bei manueller Eingabe bleibt das Standardlogo erhalten.</div>
                            </div>
                        </div>
                        <div class="mt-3" id="positions">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <h3 class="h6 mb-0">Positionen</h3>
                                <button type="button" id="templates" class="btn btn-sm btn-outline-secondary"><?= icon('bookmark-star') ?> Vorlagen</button>
                            </div>
                            <div id="item-head" class="position-grid small text-body-secondary mb-1" aria-hidden="true">
                                <span></span><span>Menge</span><span>Bezeichnung</span>
                            </div>
                            <div id="case-items" class="vstack gap-2"></div>
                            <div class="text-body-secondary small" id="no-items" hidden>Keine Positionen</div>
                            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" id="add-item"><?= icon('plus-lg') ?> Position hinzufügen</button>
                            <div class="visually-hidden" role="status" id="item-status"></div>
                            <template id="item-row">
                                <div class="position-grid">
                                    <button type="button" class="btn item-icon" data-move aria-keyshortcuts="ArrowUp ArrowDown" title="Ziehen oder mit den Pfeiltasten verschieben"><?= icon('grip-vertical') ?></button>
                                    <input type="number" class="form-control" data-quantity min="1" max="9999" step="1" inputmode="numeric" placeholder="–" title="Menge, leer für Positionen ohne Mengenangabe">
                                    <div class="item-description position-relative">
                                        <input class="form-control" data-description required maxlength="3000" placeholder="z. B. Kaltgerätekabel" autocomplete="off"
                                            role="combobox" aria-autocomplete="list" aria-expanded="false">
                                        <div class="template-suggestions dropdown-menu shadow-sm" role="listbox" aria-label="Vorschläge aus Vorlagen und Cases" hidden></div>
                                    </div>
                                    <?php if ($admin): ?><button type="button" class="btn item-icon" data-bookmark title="Als Vorlage speichern"><?= icon('bookmark-plus') ?></button><?php endif ?>
                                    <button type="button" class="btn item-icon" data-remove title="Position entfernen"><?= icon('trash3') ?></button>
                                </div>
                            </template>
                        </div>
                    </fieldset>
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                        <button class="btn btn-primary" id="save"><?= icon('floppy') ?> Speichern</button>
                        <button type="button" class="btn btn-outline-secondary" id="cancel" hidden>Verwerfen</button>
                        <span class="small text-body-secondary ms-auto" id="status" role="status"></span>
                    </div>
                </form>
                <div class="alert alert-danger mt-3 mb-0" id="error" role="alert" hidden></div>
                <hr class="my-3">
                <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-2">
                    <h3 class="h6 mb-0">Druckvorschau</h3>
                    <span class="text-body-secondary small">178 × 127 mm</span>
                </div>
                <div id="preview" class="bg-white rounded"></div>
                <div id="print-warning" class="alert alert-warning mb-0" role="alert" hidden></div>
                <?php if ($admin && !$brand['print_logo']): ?>
                    <a class="mt-3 small align-self-center" id="add-logo" href="index.php?page=system#design"><?= icon('image') ?> Firmenlogo hinterlegen</a>
                <?php endif ?>
            </div>
        </section>
    </div>
    <div class="modal fade" id="bulk-dialog" tabindex="-1" aria-hidden="true" aria-labelledby="bulk-title" aria-describedby="bulk-explanation">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="bulk-title"></h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Schließen"></button>
                </div>
                <div class="modal-body">
                    <p id="bulk-explanation"></p>
                    <p id="bulk-filter-warning" class="alert alert-warning py-2 small" hidden></p>
                    <ul id="bulk-cases" class="list-group list-group-flush"></ul>
                </div>
                <div class="modal-footer">
                    <div id="bulk-error" class="alert alert-danger w-100" role="alert" hidden></div>
                    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Abbrechen</button>
                    <button type="button" id="bulk-confirm"></button>
                </div>
            </div>
        </div>
    </div>
    <?php if ($admin && !$archived): ?>
        <div class="modal fade" id="owner-dialog" tabindex="-1" aria-hidden="true" aria-labelledby="owner-title">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <form id="owner-form" class="modal-content" method="post" enctype="multipart/form-data" data-logo-limit="<?= logoUploadLimit() ?>">
                    <?php csrf('create_owner_profile') ?>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="owner-title">Owner-Profil anlegen</h2>
                        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Schließen"></button>
                    </div>
                    <div class="modal-body vstack gap-2">
                        <p class="mb-1">Das Profil steht dem ganzen Team zur Auswahl. Unter „System → Owner-Profile“ kannst du es später bearbeiten.</p>
                        <?php ownerProfileFields() ?>
                        <div class="alert alert-danger mb-0" id="owner-error" role="alert" hidden></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Abbrechen</button>
                        <button type="submit" class="btn btn-primary">Anlegen und auswählen</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif ?>
    <?php templateDialog($admin) ?>
    <div class="modal fade" id="export-dialog" tabindex="-1" aria-hidden="true" aria-labelledby="export-title">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content" id="pdf-form">
                <div class="modal-header">
                    <h2 id="export-title" class="modal-title fs-5">PDF exportieren</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Schließen"></button>
                </div>
                <div class="modal-body vstack gap-3">
                    <div>
                        <div class="small text-body-secondary d-flex justify-content-between mb-1"><span>Reihenfolge</span><span>Exemplare</span></div>
                        <div class="export-items" id="export-items"></div>
                    </div>
                    <label>Erstes Label auf dem A4-Bogen
                        <select id="position" class="form-select"><option value="top">Oben</option><option value="bottom">Unten</option></select>
                    </label>
                    <div>
                        <label class="form-check"><input class="form-check-input" type="checkbox" id="cut" checked> Magentafarbene Schnittkontur</label>
                        <label class="form-check"><input class="form-check-input" type="checkbox" id="mark-printed" aria-describedby="mark-printed-hint" checked> Beim Export als gedruckt markieren</label>
                        <div class="form-text mt-0 mb-2" id="mark-printed-hint" hidden></div>
                        <label class="form-check mb-0"><input class="form-check-input" type="checkbox" id="reserve"> Ein Leerlabel mit Owner und Logo anhängen</label>
                        <label class="d-block mt-2" id="reserve-options" hidden>Owner für das Leerlabel<select class="form-select" id="reserve-owner"></select></label>
                    </div>
                    <div class="bg-body-tertiary p-3 rounded">
                        <div id="pages" class="fw-semibold" role="status"></div>
                        <div class="small">Auf A4 in tatsächlicher Größe (100 %) drucken.</div>
                    </div>
                    <div id="pdf-error" class="alert alert-danger" role="alert" hidden></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Abbrechen</button>
                    <button id="download" type="submit" class="btn btn-primary"><?= icon('download') ?> PDF herunterladen</button>
                </div>
            </form>
        </div>
    </div>
<?php }

function templateDialog(bool $admin): void { ?>
    <div class="modal fade" id="template-dialog" tabindex="-1" aria-hidden="true" aria-labelledby="template-title">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="template-title">Positionsvorlagen</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Schließen"></button>
                </div>
                <div class="modal-body">
                    <section id="template-picker">
                        <div class="d-flex gap-2">
                            <input id="template-search" class="form-control" type="search" placeholder="Vorlagen suchen" aria-label="Vorlagen suchen">
                            <?php if ($admin): ?>
                                <button type="button" class="btn btn-outline-secondary text-nowrap" id="template-new"><?= icon('plus-lg') ?> Neu</button>
                            <?php endif ?>
                        </div>
                        <div class="form-text mb-2">Wähle eine Vorlage, um die Position zum Case hinzuzufügen.</div>
                        <div class="list-group list-group-flush" id="template-list"></div>
                    </section>
                    <?php if ($admin): ?>
                        <form id="template-form" method="post" class="vstack gap-3" hidden>
                            <?php csrf('save_template') ?>
                            <input type="hidden" name="index">
                            <div class="d-flex gap-2">
                                <label class="copies">Menge<input class="form-control" type="number" min="1" max="9999" name="quantity" required inputmode="numeric"></label>
                                <label class="flex-grow-1">Bezeichnung<input class="form-control" name="description" maxlength="200" required></label>
                            </div>
                            <div class="small text-body-secondary">Vorlagen gelten für das ganze Team. Bereits angelegte Positionen bleiben unverändert.</div>
                            <div class="alert alert-danger mb-0" id="template-error" role="alert" hidden></div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <button type="submit" class="btn btn-primary"><?= icon('floppy') ?> Vorlage speichern</button>
                                <button type="button" class="btn btn-outline-secondary" id="template-back">Abbrechen</button>
                                <button type="button" class="btn btn-outline-danger ms-auto" id="template-delete" aria-label="Vorlage löschen" title="Vorlage löschen"><?= icon('trash3') ?></button>
                            </div>
                        </form>
                    <?php endif ?>
                </div>
            </div>
        </div>
    </div>
<?php }
