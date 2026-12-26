<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
return ['root_levels'=>2,'repository'=>'Wiwaltill/Tourlabel-Creator','scope'=>['app/','public/','portal-version.json'],'protected'=>['storage/','private/','public/uploads/','tmp/','output/']];
