<?php
declare(strict_types=1);
if (($user['role'] ?? '') !== 'admin') { http_response_code(403); exit('Dieser Bereich ist Administratoren vorbehalten.'); }
require_once __DIR__.'/portal-updater/controller.php';
$updateState=PortalSuiteUpdater\run([
 'root'=>dirname(__DIR__),'webroot'=>dirname(__DIR__).'/public','state'=>dirname(DB_FILE).'/.portal-updater',
 'name'=>APP_NAME,'repository'=>'Wiwaltill/Tourlabel-Creator','manifest'=>'portal-version.json',
 'allowed'=>['app/','public/','portal-version.json','LICENSE','README.md'],
 'protected'=>['storage/','private/','public/uploads/'], 'retired'=>['app/suite-ui/footer.php'],
 'required'=>['public/assets/session-watch.js','app/AccountUi.php','app/portal-updater/brand.php','app/portal-pairing/Http.php','app/portal-pairing/Wizard.php','app/portal-pairing-adapter.php','public/assets/portal-pairing.js','public/portal-setup.php','app/portal-updater/cleanup.php','app/portal-updater/program-files.php','app/saml/AuthUi.php','app/saml/SamlSp.php','app/saml/vendor/autoload.php','app/saml/vendor/onelogin/php-saml/src/Saml2/Response.php','public/assets/suite-ui.js','public/assets/suite-ui.css','app/core.php','app/layout.php','app/updater.php','public/index.php','public/.htaccess','public/assets/updater-ui.js','portal-version.json','app/portal-updater/controller.php','app/portal-updater/engine.php','app/portal-updater/view.php','app/portal-updater/maintenance.php','app/portal-updater/footer.php','app/portal-updater/ui.js'],
 'url'=>'index.php?page=updates','is_admin'=>true,'csrf_name'=>'csrf','csrf'=>$_SESSION['csrf']
]);
top('Updates','updates',$brand,$user,$config);
PortalSuiteUpdater\render($updateState);
?>
<script src="assets/updater-ui.js?v=<?= (int)filemtime(dirname(__DIR__).'/public/assets/updater-ui.js') ?>" defer></script>
<?php bottom(); ?>
