<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/laravel/app/Shared/Domain/Workflows/Services/RoleWorkflow.php';
require_once dirname(__DIR__).'/laravel/app/Shared/Domain/Workflows/Services/WorkflowTemplates.php';
use KarlixLaravel\Shared\Domain\Workflows\Services\RoleWorkflow;
use KarlixLaravel\Shared\Domain\Workflows\Services\WorkflowTemplates;
$templates=WorkflowTemplates::all();if(count($templates)!==5)throw new RuntimeException('five templates required');
foreach($templates as$template){$p=RoleWorkflow::preview($template['draft'],[]);foreach($p['diagnostics']as$kind=>$issues)if($issues)throw new RuntimeException($template['id'].': '.$kind);if(isset($template['draft']['permissions']))throw new RuntimeException('template must not override operational permissions');if(count($p['draft']['statuses'])>12)throw new RuntimeException('too many statuses');echo 'PASS '.$template['id'].': valid roles, reachable states and terminal paths, stable positions, no permission override'."\n";}
