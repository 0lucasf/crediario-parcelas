<?php
// Copie para config.php e ajuste o caminho do banco Firebird.
// O config.php não vai para o Git (está no .gitignore).
return [
    'host'    => 'localhost',
    'banco'   => '/caminho/para/crediario_parcelas.fdb',
    'usuario' => 'SYSDBA',
    'senha'   => 'masterkey', // troque pela senha do seu Firebird
];
