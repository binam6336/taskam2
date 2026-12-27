<?php
return array (
  0 => 
  array (
    'path' => '/admin/impersonate/exit',
    'method' => 'POST',
    'regex' => '#^/admin/impersonate/exit$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ImpersonationController',
      1 => 'stopImpersonate',
    ),
    'mw' => 
    array (
      0 => 'auth',
      1 => 'csrf',
    ),
  ),
  1 => 
  array (
    'path' => '/admin',
    'method' => 'GET',
    'regex' => '#^/admin$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\UserManagementController',
      1 => 'users',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  2 => 
  array (
    'path' => '/admin/user-categories',
    'method' => 'GET',
    'regex' => '#^/admin/user-categories$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\UserManagementController',
      1 => 'userCategories',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  3 => 
  array (
    'path' => '/admin/user-categories/defaults',
    'method' => 'GET',
    'regex' => '#^/admin/user-categories/defaults$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\UserManagementController',
      1 => 'userCategoryDefaults',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  4 => 
  array (
    'path' => '/admin/user-categories/defaults',
    'method' => 'POST',
    'regex' => '#^/admin/user-categories/defaults$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\UserManagementController',
      1 => 'saveUserCategoryDefaults',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  5 => 
  array (
    'path' => '/admin/users',
    'method' => 'POST',
    'regex' => '#^/admin/users$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\UserManagementController',
      1 => 'createUser',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  6 => 
  array (
    'path' => '/admin/users/{user}/update',
    'method' => 'POST',
    'regex' => '#^/admin/users/(?P<user>[^/]+)/update$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\UserManagementController',
      1 => 'updateUser',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  7 => 
  array (
    'path' => '/admin/users/{user}/task-quota',
    'method' => 'POST',
    'regex' => '#^/admin/users/(?P<user>[^/]+)/task-quota$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\UserManagementController',
      1 => 'updateTaskQuotaTier',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  8 => 
  array (
    'path' => '/admin/users/{user}/status',
    'method' => 'POST',
    'regex' => '#^/admin/users/(?P<user>[^/]+)/status$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\UserManagementController',
      1 => 'setStatus',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  9 => 
  array (
    'path' => '/admin/users/{user}/delete',
    'method' => 'POST',
    'regex' => '#^/admin/users/(?P<user>[^/]+)/delete$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\UserManagementController',
      1 => 'deleteUser',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  10 => 
  array (
    'path' => '/admin/users/{user}/impersonate',
    'method' => 'POST',
    'regex' => '#^/admin/users/(?P<user>[^/]+)/impersonate$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ImpersonationController',
      1 => 'impersonate',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  11 => 
  array (
    'path' => '/admin/impersonations',
    'method' => 'GET',
    'regex' => '#^/admin/impersonations$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ImpersonationController',
      1 => 'impersonations',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  12 => 
  array (
    'path' => '/admin/impersonations/end-all',
    'method' => 'POST',
    'regex' => '#^/admin/impersonations/end-all$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ImpersonationController',
      1 => 'impersonationEndAll',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  13 => 
  array (
    'path' => '/admin/impersonations/{imp}/end',
    'method' => 'POST',
    'regex' => '#^/admin/impersonations/(?P<imp>[^/]+)/end$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ImpersonationController',
      1 => 'impersonationEnd',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  14 => 
  array (
    'path' => '/admin/users/{user}/details',
    'method' => 'GET',
    'regex' => '#^/admin/users/(?P<user>[^/]+)/details$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\UserManagementController',
      1 => 'userDetails',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  15 => 
  array (
    'path' => '/admin/users/{user}/tasks',
    'method' => 'GET',
    'regex' => '#^/admin/users/(?P<user>[^/]+)/tasks$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\UserManagementController',
      1 => 'userTasks',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  16 => 
  array (
    'path' => '/admin/support',
    'method' => 'GET',
    'regex' => '#^/admin/support$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\SupportManagementController',
      1 => 'support',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  17 => 
  array (
    'path' => '/admin/support/{ticket}',
    'method' => 'GET',
    'regex' => '#^/admin/support/(?P<ticket>[^/]+)$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\SupportManagementController',
      1 => 'supportShow',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  18 => 
  array (
    'path' => '/admin/support/{ticket}/reply',
    'method' => 'POST',
    'regex' => '#^/admin/support/(?P<ticket>[^/]+)/reply$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\SupportManagementController',
      1 => 'supportReply',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  19 => 
  array (
    'path' => '/admin/support/{ticket}/status',
    'method' => 'POST',
    'regex' => '#^/admin/support/(?P<ticket>[^/]+)/status$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\SupportManagementController',
      1 => 'supportStatus',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  20 => 
  array (
    'path' => '/admin/support/{ticket}/delete',
    'method' => 'POST',
    'regex' => '#^/admin/support/(?P<ticket>[^/]+)/delete$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\SupportManagementController',
      1 => 'supportDelete',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  21 => 
  array (
    'path' => '/admin/analysis',
    'method' => 'GET',
    'regex' => '#^/admin/analysis$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ReportsController',
      1 => 'analysis',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  22 => 
  array (
    'path' => '/admin/list/{kind}',
    'method' => 'GET',
    'regex' => '#^/admin/list/(?P<kind>[^/]+)$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ProjectManagementController',
      1 => 'listing',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  23 => 
  array (
    'path' => '/admin/list/projects/{project}',
    'method' => 'GET',
    'regex' => '#^/admin/list/projects/(?P<project>[^/]+)$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ProjectManagementController',
      1 => 'projectInfo',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  24 => 
  array (
    'path' => '/admin/list/projects/{project}/{part}',
    'method' => 'GET',
    'regex' => '#^/admin/list/projects/(?P<project>[^/]+)/(?P<part>[^/]+)$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ProjectManagementController',
      1 => 'projectPart',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  25 => 
  array (
    'path' => '/admin/docs',
    'method' => 'GET',
    'regex' => '#^/admin/docs$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ReportsController',
      1 => 'panelDocs',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  26 => 
  array (
    'path' => '/admin/side-panels',
    'method' => 'GET',
    'regex' => '#^/admin/side-panels$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'sidePanels',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  27 => 
  array (
    'path' => '/admin/side-panels',
    'method' => 'POST',
    'regex' => '#^/admin/side-panels$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'sidePanelSave',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  28 => 
  array (
    'path' => '/admin/side-panels/{panel}/save',
    'method' => 'POST',
    'regex' => '#^/admin/side-panels/(?P<panel>[^/]+)/save$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'sidePanelSave',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  29 => 
  array (
    'path' => '/admin/side-panels/{panel}/credentials',
    'method' => 'POST',
    'regex' => '#^/admin/side-panels/(?P<panel>[^/]+)/credentials$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'sidePanelCredentials',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  30 => 
  array (
    'path' => '/admin/side-panels/{panel}/delete',
    'method' => 'POST',
    'regex' => '#^/admin/side-panels/(?P<panel>[^/]+)/delete$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'sidePanelDelete',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  31 => 
  array (
    'path' => '/admin/security',
    'method' => 'GET',
    'regex' => '#^/admin/security$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\SecurityController',
      1 => 'security',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  32 => 
  array (
    'path' => '/admin/ai-usage',
    'method' => 'GET',
    'regex' => '#^/admin/ai-usage$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\QuotaController',
      1 => 'aiUsage',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  33 => 
  array (
    'path' => '/admin/ai-usage/defaults',
    'method' => 'POST',
    'regex' => '#^/admin/ai-usage/defaults$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\QuotaController',
      1 => 'aiDefaults',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  34 => 
  array (
    'path' => '/admin/ai-usage/{user}/quota',
    'method' => 'POST',
    'regex' => '#^/admin/ai-usage/(?P<user>[^/]+)/quota$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\QuotaController',
      1 => 'aiQuota',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  35 => 
  array (
    'path' => '/admin/storage/users/{user}/quota',
    'method' => 'POST',
    'regex' => '#^/admin/storage/users/(?P<user>[^/]+)/quota$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\QuotaController',
      1 => 'storageUserSave',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  36 => 
  array (
    'path' => '/admin/storage/defaults',
    'method' => 'POST',
    'regex' => '#^/admin/storage/defaults$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\QuotaController',
      1 => 'storageDefaults',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  37 => 
  array (
    'path' => '/admin/storage',
    'method' => 'GET',
    'regex' => '#^/admin/storage$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\QuotaController',
      1 => 'storageUsers',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  38 => 
  array (
    'path' => '/admin/storage/users/{user}',
    'method' => 'GET',
    'regex' => '#^/admin/storage/users/(?P<user>[^/]+)$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\QuotaController',
      1 => 'storageProjects',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  39 => 
  array (
    'path' => '/admin/storage/projects/{project}',
    'method' => 'GET',
    'regex' => '#^/admin/storage/projects/(?P<project>[^/]+)$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\QuotaController',
      1 => 'storageProject',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  40 => 
  array (
    'path' => '/admin/storage/projects/{project}/quota',
    'method' => 'POST',
    'regex' => '#^/admin/storage/projects/(?P<project>[^/]+)/quota$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\QuotaController',
      1 => 'storageSave',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  41 => 
  array (
    'path' => '/admin/access',
    'method' => 'GET',
    'regex' => '#^/admin/access$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\AccessController',
      1 => 'access',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  42 => 
  array (
    'path' => '/admin/access/roles',
    'method' => 'POST',
    'regex' => '#^/admin/access/roles$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\AccessController',
      1 => 'accessRolesSave',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  43 => 
  array (
    'path' => '/admin/access/roles/reset',
    'method' => 'POST',
    'regex' => '#^/admin/access/roles/reset$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\AccessController',
      1 => 'accessRolesReset',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  44 => 
  array (
    'path' => '/admin/access/users/{user}',
    'method' => 'POST',
    'regex' => '#^/admin/access/users/(?P<user>[^/]+)$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\AccessController',
      1 => 'accessUserSave',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  45 => 
  array (
    'path' => '/admin/content/sidebar',
    'method' => 'GET',
    'regex' => '#^/admin/content/sidebar$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'contentSidebar',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  46 => 
  array (
    'path' => '/admin/content/sidebar',
    'method' => 'POST',
    'regex' => '#^/admin/content/sidebar$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'contentSidebarSave',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  47 => 
  array (
    'path' => '/admin/content/sidebar/reset',
    'method' => 'POST',
    'regex' => '#^/admin/content/sidebar/reset$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'contentSidebarReset',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  48 => 
  array (
    'path' => '/admin/content/tour',
    'method' => 'GET',
    'regex' => '#^/admin/content/tour$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'contentTour',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  49 => 
  array (
    'path' => '/admin/content/board',
    'method' => 'GET',
    'regex' => '#^/admin/content/board$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'contentBoard',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  50 => 
  array (
    'path' => '/admin/content/board/data',
    'method' => 'GET',
    'regex' => '#^/admin/content/board/data$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'contentBoardData',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  51 => 
  array (
    'path' => '/admin/content/board',
    'method' => 'POST',
    'regex' => '#^/admin/content/board$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'contentBoardSave',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  52 => 
  array (
    'path' => '/admin/content/tour/{id}',
    'method' => 'POST',
    'regex' => '#^/admin/content/tour/(?P<id>[^/]+)$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'contentTourSave',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  53 => 
  array (
    'path' => '/admin/content/placeholders',
    'method' => 'GET',
    'regex' => '#^/admin/content/placeholders$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'contentPlaceholders',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  54 => 
  array (
    'path' => '/admin/content/placeholders/{id}',
    'method' => 'POST',
    'regex' => '#^/admin/content/placeholders/(?P<id>[^/]+)$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'contentPlaceholderSave',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  55 => 
  array (
    'path' => '/admin/content/errors',
    'method' => 'GET',
    'regex' => '#^/admin/content/errors$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'contentErrors',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  56 => 
  array (
    'path' => '/admin/content/errors/{id}',
    'method' => 'POST',
    'regex' => '#^/admin/content/errors/(?P<id>[^/]+)$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\ContentController',
      1 => 'contentErrorSave',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  57 => 
  array (
    'path' => '/admin/data/encrypt/status',
    'method' => 'GET',
    'regex' => '#^/admin/data/encrypt/status$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\SecurityController',
      1 => 'encryptionStatus',
    ),
    'mw' => 
    array (
      0 => 'admin',
    ),
  ),
  58 => 
  array (
    'path' => '/admin/data/encrypt/tick',
    'method' => 'POST',
    'regex' => '#^/admin/data/encrypt/tick$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\SecurityController',
      1 => 'encryptionTick',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  59 => 
  array (
    'path' => '/admin/data/encrypt',
    'method' => 'POST',
    'regex' => '#^/admin/data/encrypt$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\SecurityController',
      1 => 'encryptData',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
  60 => 
  array (
    'path' => '/admin/chat/encrypt',
    'method' => 'POST',
    'regex' => '#^/admin/chat/encrypt$#u',
    'handler' => 
    array (
      0 => 'KarlixLaravel\\Modules\\Admin\\Http\\Controllers\\SecurityController',
      1 => 'chatEncrypt',
    ),
    'mw' => 
    array (
      0 => 'admin',
      1 => 'csrf',
    ),
  ),
);
