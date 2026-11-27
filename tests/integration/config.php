<?php
// Configuration used only by the local integration runner with its private Unix socket.
return [
    'components' => [
        'db' => ['connectionString' => getenv('LCEP_DSN'), 'username' => 'root', 'password' => '',
            'emulatePrepare' => true, 'charset' => 'utf8mb4', 'tablePrefix' => 'ep_test_'],
        'session' => ['sessionName' => 'LS-ELECTION-TEST', 'class' => 'application.core.web.DbHttpSession',
            'connectionID' => 'db', 'sessionTableName' => '{{sessions}}'],
        'urlManager' => ['urlFormat' => 'path', 'rules' => [], 'showScriptName' => true],
    ],
    'config' => ['debug' => 0, 'debugsql' => 0, 'RPCInterface' => 'json'],
];
