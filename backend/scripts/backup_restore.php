<?php
declare(strict_types=1);

/**
 * Copia todos los datos entre la base principal y la de respaldo.
 * Uso: php backup_restore.php backup | restore
 */
$primary='biblioteca_roy_ordonez';
$backup='biblioteca_roy_ordonez_respaldo';
$tables=['socios','usuarios','libros','ejemplares','prestamos','movimientos','notificaciones'];
$operation=strtolower($argv[1]??'');
if (!in_array($operation,['backup','restore'],true)) {
    fwrite(STDERR,"Uso: php backup_restore.php backup|restore\n");
    exit(2);
}

$host=getenv('DB_HOST')?:'127.0.0.1';
$port=(int)(getenv('DB_PORT')?:3306);
$user=getenv('DB_USER')?:'root';
$password=getenv('DB_PASS')?:'';
$db=new PDO("mysql:host={$host};port={$port};dbname={$primary};charset=utf8mb4",$user,$password,[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
]);

/** Comprueba que existan las dos bases y las seis tablas esperadas. */
$required=array_fill_keys($tables,true);
$stmt=$db->prepare("SELECT TABLE_SCHEMA,TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA IN (:main,:backup)");
$stmt->execute(['main'=>$primary,'backup'=>$backup]);
$found=[];
foreach($stmt->fetchAll() as $row) $found[$row['TABLE_SCHEMA']][$row['TABLE_NAME']]=true;
foreach([$primary,$backup] as $schema) {
    foreach(array_keys($required) as $table) {
        if(empty($found[$schema][$table])) {
            fwrite(STDERR,"Falta la tabla {$schema}.{$table}. Importa primero los dos archivos SQL.\n");
            exit(1);
        }
    }
}

if($operation==='restore') {
    fwrite(STDOUT,"La restauración reemplazará los datos actuales de {$primary} con los del respaldo.\nEscribe RESTAURAR para continuar: ");
    $confirmation=trim((string)fgets(STDIN));
    if($confirmation!=='RESTAURAR') { fwrite(STDOUT,"Restauración cancelada.\n"); exit(0); }
    $source=$backup; $target=$primary;
} else {
    $source=$primary; $target=$backup;
}

try {
    $db->beginTransaction();
    $db->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach(array_reverse($tables) as $table) $db->exec("DELETE FROM `{$target}`.`{$table}`");
    foreach($tables as $table) $db->exec("INSERT INTO `{$target}`.`{$table}` SELECT * FROM `{$source}`.`{$table}`");
    $db->exec('SET FOREIGN_KEY_CHECKS=1');
    $db->commit();
    $label=$operation==='backup'?'Respaldo actualizado':'Base principal restaurada';
    fwrite(STDOUT,"{$label} correctamente: {$source} -> {$target}.\n");
} catch(Throwable $error) {
    if($db->inTransaction()) $db->rollBack();
    try { $db->exec('SET FOREIGN_KEY_CHECKS=1'); } catch(Throwable $ignored) {}
    fwrite(STDERR,"No se pudo completar la operación: {$error->getMessage()}\n");
    exit(1);
}
