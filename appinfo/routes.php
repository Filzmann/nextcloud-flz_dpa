<?php
return ['routes'=>[
 ['name'=>'page#index','url'=>'/','verb'=>'GET'],
 // DC-01: Demo-Pack über die Admin-Oberfläche (CSRF-geschützt, serverseitiger Admin-Check im Controller)
 ['name'=>'demo_admin#install','url'=>'/api/admin/demo-pack/install','verb'=>'POST'],
 ['name'=>'demo_admin#cleanup','url'=>'/api/admin/demo-pack/cleanup','verb'=>'POST'],
 // ZM-02 erste Ausbaustufe: Fall-API über dem persistenten Anwendungsservice.
 // Schreibrouten ohne NoCSRFRequired (CSRF durch das Framework); show ist read-only.
 ['name'=>'case_api#create','url'=>'/api/cases','verb'=>'POST'],
 ['name'=>'case_api#list','url'=>'/api/cases','verb'=>'GET'],
 ['name'=>'case_api#user_search','url'=>'/api/users/search','verb'=>'GET'],
 ['name'=>'case_api#show','url'=>'/api/cases/{id}','verb'=>'GET'],
 ['name'=>'case_api#br_hours','url'=>'/api/cases/{id}/br-hours','verb'=>'POST'],
 ['name'=>'case_api#gf_hours','url'=>'/api/cases/{id}/gf-hours','verb'=>'POST'],
 ['name'=>'case_api#add_contribution','url'=>'/api/cases/{id}/contributions','verb'=>'POST'],
 ['name'=>'case_api#revise_contribution','url'=>'/api/cases/{id}/contributions/{contributionId}','verb'=>'POST'],
 ['name'=>'case_api#set_documentation','url'=>'/api/cases/{id}/documentation','verb'=>'POST'],
 ['name'=>'case_api#release','url'=>'/api/cases/{id}/release','verb'=>'POST'],
 ['name'=>'case_api#revoke','url'=>'/api/cases/{id}/revoke','verb'=>'POST'],
 ['name'=>'case_api#confirm_closure','url'=>'/api/cases/{id}/confirm-closure','verb'=>'POST'],
 ['name'=>'case_api#confirm_reopening','url'=>'/api/cases/{id}/confirm-reopening','verb'=>'POST'],
 ['name'=>'case_api#withdraw_confirmation','url'=>'/api/cases/{id}/withdraw-confirmation','verb'=>'POST'],
 ['name'=>'case_api#set_status','url'=>'/api/cases/{id}/status','verb'=>'POST'],
 ['name'=>'case_api#set_d_mark','url'=>'/api/cases/{id}/d-mark','verb'=>'POST'],
 ['name'=>'case_api#set_security','url'=>'/api/cases/{id}/security','verb'=>'POST'],
 ['name'=>'case_api#add_extension','url'=>'/api/cases/{id}/extension','verb'=>'POST'],
 ['name'=>'case_api#pause','url'=>'/api/cases/{id}/pause','verb'=>'POST'],
 ['name'=>'case_api#resume','url'=>'/api/cases/{id}/resume','verb'=>'POST'],
 ['name'=>'case_api#log','url'=>'/api/cases/{id}/log','verb'=>'GET'],
 ['name'=>'case_api#add_log','url'=>'/api/cases/{id}/log','verb'=>'POST'],
 // ZM-02: native Admin-Gruppenkonfiguration (CSRF-geschützt, serverseitiger Admin-Check)
 ['name'=>'admin_config#set_role_groups','url'=>'/api/admin/role-groups','verb'=>'POST'],
 ['name'=>'admin_config#set_additional_statuses','url'=>'/api/admin/additional-statuses','verb'=>'POST'],
 // ZM-02: Fallgruppen-Whitelist (DSB administriert, Admin-Fallback ohne benannten DSB)
 ['name'=>'admin_config#set_case_groups','url'=>'/api/admin/case-groups','verb'=>'POST'],
 ['name'=>'admin_config#set_extension_cutoff_day','url'=>'/api/admin/extension-cutoff-day','verb'=>'POST'],
 ['name'=>'admin_config#set_comparison_months','url'=>'/api/admin/comparison-months','verb'=>'POST'],
]];
