<?php
declare(strict_types=1);

$host=getenv('DB_HOST') ?: '127.0.0.1';
$port=getenv('DB_PORT') ?: '3306';
$user=getenv('DB_USER') ?: 'root';
$pass=getenv('DB_PASS') ?: '';
$sqlFile=__DIR__ . '/../../database/roy_ordonez_principal.sql';
$sql=file_get_contents($sqlFile);
if ($sql===false) {
    fwrite(STDERR,"No se pudo leer el esquema SQL principal.\n");
    exit(1);
}

$db=new PDO("mysql:host={$host};port={$port};charset=utf8mb4",$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$statements=preg_split('/;\s*(?:\r?\n|$)/',$sql) ?: [];
foreach ($statements as $statement) {
    if (trim($statement)!=='') $db->exec($statement);
}

echo "Esquema principal y datos ficticios importados correctamente.\n";
