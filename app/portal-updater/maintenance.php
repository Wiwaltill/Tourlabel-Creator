<?php
declare(strict_types=1);
namespace PortalSuiteUpdater;
function maintenance(string $state, bool $recovery, string $url): void {
    if (!is_file($state.'/update-in-progress.json') || $recovery) return;
    http_response_code(503);header('Retry-After: 60');header('Cache-Control: no-store');header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><title>Wartung</title><h1>Update wird installiert</h1><p>Bitte später erneut versuchen. Nach einem unterbrochenen Update können Administratoren den vorherigen Code wiederherstellen.</p><a href="'.htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'">Updater öffnen</a></html>';exit;
}
