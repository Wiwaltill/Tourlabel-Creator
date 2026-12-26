<?php
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');http_response_code(405);exit;}
echo json_encode(['version'=>1,'application'=>'tourlabel-creator'],JSON_THROW_ON_ERROR);
