<?php
declare(strict_types=1);
namespace PortalSuiteUi;
/** Shared footer: local rendering only; release checks belong to the updater. */
function footer(string $name, string $repository, ?string $updates): void {
    $escape=static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');
    $linkClass='d-inline-flex text-nowrap align-items-center gap-1 link-secondary link-underline-opacity-0 link-underline-opacity-100-hover';
?>
<footer data-suite-footer class="border-top bg-body py-3 mt-auto d-print-none">
  <div class="container d-flex flex-nowrap justify-content-between align-items-center gap-2 small text-body-secondary">
    <span class="text-nowrap">&copy; <?= date('Y') ?> TiLL Esser<span class="d-none d-sm-inline"> · <?= $escape($name) ?></span></span>
    <nav aria-label="Footer" class="d-flex flex-nowrap align-items-center gap-3">
      <a class="<?= $linkClass ?>" href="https://github.com/<?= $escape($repository) ?>" target="_blank" rel="noopener noreferrer" aria-label="GitHub (öffnet in einem neuen Tab)" title="GitHub"><svg class="bi bi-github" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"> <path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82A7.65 7.65 0 0 1 8 3.87c.68 0 1.36.09 2 .26 1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8z"/> </svg><span class="d-none d-sm-inline" aria-hidden="true">GitHub</span></a>
      <?php if ($updates !== null): ?><a class="<?= $linkClass ?>" href="<?= $escape($updates) ?>" aria-label="Updates" title="Updates"><svg class="bi bi-arrow-repeat" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M11.534 7h3.932a.25.25 0 0 1 .192.41l-1.966 2.36a.25.25 0 0 1-.384 0l-1.966-2.36a.25.25 0 0 1 .192-.41m-11 2h3.932a.25.25 0 0 0 .192-.41L2.692 6.23a.25.25 0 0 0-.384 0L.342 8.59A.25.25 0 0 0 .534 9"/><path fill-rule="evenodd" d="M8 3a5 5 0 0 0-4.546 2.914.5.5 0 0 1-.908-.417A6 6 0 0 1 14 8a.5.5 0 0 1-1 0 5 5 0 0 0-5-5M2.5 7.5A.5.5 0 0 1 3 8a5 5 0 0 0 9.546 2.086.5.5 0 0 1 .908.417A6 6 0 0 1 2 8a.5.5 0 0 1 .5-.5"/></svg><span class="d-none d-sm-inline" aria-hidden="true">Updates</span></a><?php endif ?>
    </nav>
  </div>
</footer>
<?php }
