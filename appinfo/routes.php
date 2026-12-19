<?php
return ['routes'=>[
 ['name'=>'page#index','url'=>'/','verb'=>'GET'],
 // DC-01: Demo-Pack über die Admin-Oberfläche (CSRF-geschützt, serverseitiger Admin-Check im Controller)
 ['name'=>'demo_admin#install','url'=>'/api/admin/demo-pack/install','verb'=>'POST'],
 ['name'=>'demo_admin#cleanup','url'=>'/api/admin/demo-pack/cleanup','verb'=>'POST'],
]];
