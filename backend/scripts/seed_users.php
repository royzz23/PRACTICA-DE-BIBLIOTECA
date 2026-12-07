<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/Config/database.php';

/** Crea las dos cuentas de demostración y datos iniciales en una base. */
function seedDatabase(PDO $db): void
{
    // Desactiva las cuentas de muestra anteriores y conserva sus referencias históricas.
    $db->exec("UPDATE usuarios SET activo=0, correo=CONCAT('archivado-',id,'-',correo) WHERE correo IN ('bibliotecario@demo.test','socio1@demo.test','socio2@demo.test')");
    $accounts=[
        ['socio_id'=>null,'nombre'=>'Administrador Roy','correo'=>'admin@demo.test','password'=>'Admin123!','rol'=>'admin'],
        ['socio_id'=>1,'nombre'=>'Cliente Demo','correo'=>'cliente@demo.test','password'=>'Cliente123!','rol'=>'cliente'],
    ];
    $stmt=$db->prepare("INSERT INTO usuarios (socio_id,nombre,correo,password_hash,rol) VALUES (:socio,:nombre,:correo,:hash,:rol) ON DUPLICATE KEY UPDATE socio_id=VALUES(socio_id),nombre=VALUES(nombre),password_hash=VALUES(password_hash),rol=VALUES(rol),activo=1");
    foreach($accounts as $account) {
        $stmt->execute(['socio'=>$account['socio_id'],'nombre'=>$account['nombre'],'correo'=>$account['correo'],'hash'=>password_hash($account['password'],PASSWORD_DEFAULT),'rol'=>$account['rol']]);
    }

    // Incluye un préstamo vigente de demostración en LIB-003. LIB-001 queda disponible.
    $adminId=(int)$db->query("SELECT id FROM usuarios WHERE correo='admin@demo.test'")->fetchColumn();
    $memberId=(int)$db->query("SELECT id FROM socios WHERE codigo='SOC-002'")->fetchColumn();
    $copy=$db->query("SELECT id,estado FROM ejemplares WHERE codigo='LIB-003'")->fetch();
    if ($copy && $copy['estado']==='disponible') {
        $check=$db->prepare('SELECT COUNT(*) FROM prestamos WHERE ejemplar_id=:id');
        $check->execute(['id'=>$copy['id']]);
        if ((int)$check->fetchColumn()===0) {
            $db->beginTransaction();
            try {
                $due=date('Y-m-d',strtotime('+14 days'));
                $loan=$db->prepare("INSERT INTO prestamos (socio_id,ejemplar_id,fecha_entrega,fecha_vencimiento,estado,registrado_por) VALUES (:socio,:ejemplar,:entrega,:vence,'activo',:admin)");
                $loan->execute(['socio'=>$memberId,'ejemplar'=>$copy['id'],'entrega'=>date('Y-m-d'),'vence'=>$due,'admin'=>$adminId]);
                $loanId=(int)$db->lastInsertId();
                $db->prepare("UPDATE ejemplares SET estado='prestado' WHERE id=:id")->execute(['id'=>$copy['id']]);
                $db->prepare("INSERT INTO movimientos (prestamo_id,usuario_id,tipo,detalle) VALUES (:loan,:admin,'prestamo','Préstamo vigente de demostración')")->execute(['loan'=>$loanId,'admin'=>$adminId]);
                $db->commit();
            } catch(Throwable $error) { if($db->inTransaction()) $db->rollBack(); throw $error; }
        }
    }
}

$primary=Database::connect();
seedDatabase($primary);
$host=getenv('DB_HOST') ?: '127.0.0.1';
$port=getenv('DB_PORT') ?: 3306;
$user=getenv('DB_USER') ?: 'root';
$pass=getenv('DB_PASS') ?: '';
$server=new PDO("mysql:host={$host};port={$port};charset=utf8mb4",$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$backupExists=$server->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='biblioteca_roy_ordonez_respaldo'")->fetchColumn()>0;
if ($backupExists) {
    $backup=new PDO("mysql:host={$host};port={$port};dbname=biblioteca_roy_ordonez_respaldo;charset=utf8mb4",$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    seedDatabase($backup);
}
echo $backupExists
    ? "Cuentas y datos de demostración creados en las bases principal y de respaldo.\n"
    : "Cuentas y datos de demostración creados en la base principal.\n";


