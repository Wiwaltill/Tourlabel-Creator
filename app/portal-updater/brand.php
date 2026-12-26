<?php
declare(strict_types=1);
namespace PortalSuiteUi;

/** Shared header identity; all URLs and text are escaped at the output boundary. */
function brand(string $company,string $companyLogo,string $application,string $applicationLogo): void
{
    $e=static fn(string $text): string=>htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    if($companyLogo!=='')echo '<img class="suite-company-logo" src="'.$e($companyLogo).'" alt="">';
    else echo '<span class="suite-company-placeholder" aria-hidden="true">'.(preg_match('/\A\X/u',$company,$match)?$e(strtoupper($match[0])):'•').'</span>';
    if($company!=='')echo '<span class="suite-company-name">'.$e($company).'</span>';
    echo '<span class="suite-brand-divider" aria-hidden="true"></span><img class="suite-app-logo" src="'.$e($applicationLogo).'" alt=""><span class="suite-app-name">'.$e($application).'</span>';
}
