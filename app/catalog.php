<?php
declare(strict_types=1);

// Templates are shared defaults. Inserting one into a case always makes an independent copy.
function itemCatalog(PDO $db): array
{
    $saved = setting($db, 'item_catalog');
    if ($saved !== null) {
        return $saved;
    }
    $defaults = [
        'Kaltgerätekabel', 'Mehrfachsteckdose', 'Netzwerkkabel', 'Schuko-Verlängerung',
        'powerCON Einspeisung', 'powerCON TRUE1 Einspeisung', 'XLR-Kabel', 'XLR-Patchkabel',
        'DMX-Kabel', 'HDMI-Kabel', 'USB-Kabel', 'Safety',
    ];
    return [
        'version' => 1,
        'items' => array_map(static fn($text) => ['quantity' => 1, 'description' => $text], $defaults),
    ];
}

function changeTemplate(PDO $db, array $data, bool $remove): array
{
    $db->beginTransaction();
    try {
        $catalog = itemCatalog($db);
        if (value($data, 'version') !== (string)$catalog['version']) {
            throw new DomainException('Die Vorlagen wurden inzwischen geändert. Sichere dein Case und lade die Seite neu.');
        }
        $key = value($data, 'index');
        $create = $key === 'new';
        if ((!$create || $remove) && !isset($catalog['items'][$key])) {
            throw new DomainException('Diese Vorlage wurde nicht gefunden.');
        }
        if ($remove) {
            array_splice($catalog['items'], (int)$key, 1);
        } else {
            $quantity = filter_var(value($data, 'quantity'), FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 9999]]);
            if ($quantity === false) {
                throw new DomainException('Bitte gib eine Menge von 1 bis 9999 ein.');
            }
            $description = shortText(value($data, 'description'), 'Bezeichnung', 200);
            foreach ($catalog['items'] as $i => $item) {
                if ((string)$i !== $key && mb_strtolower($description) === mb_strtolower($item['description'])) {
                    throw new DomainException('Eine Vorlage mit dieser Bezeichnung ist bereits vorhanden.');
                }
            }
            if ($create && count($catalog['items']) >= 500) {
                throw new DomainException('Es sind bereits 500 Vorlagen gespeichert.');
            }
            $catalog['items'][$create ? count($catalog['items']) : (int)$key] = compact('quantity', 'description');
        }
        $catalog['version']++;
        storeSetting($db, 'item_catalog', $catalog);
        $db->commit();
        return $catalog;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
