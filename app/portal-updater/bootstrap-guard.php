<?php
declare(strict_types=1);
namespace PortalSuiteUpdater;
/** Install the fixed private-root rule when an older updater could not copy the new root file. */
function ensure_private_root_guard(string $root): bool
{
    $root = realpath($root);
    if ($root === false) return false;
    $path = $root . '/.htaccess';
    if (is_link($path)) return false;
    if (file_exists($path)) return is_file($path);
    // Exclusive creation never truncates an existing administrator file.
    $handle = @fopen($path, 'x');
    if ($handle === false) {
        clearstatcache(true, $path);
        return !is_link($path) && is_file($path);
    }
    try {
        $contents = "Require all denied\n";
        return fwrite($handle, $contents) === strlen($contents) && fflush($handle) && chmod($path, 0644);
    } catch (\Throwable $error) { return false; }
    finally { fclose($handle); }
}
