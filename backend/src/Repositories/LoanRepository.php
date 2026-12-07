<?php
declare(strict_types=1);

/** Acceso a datos del catálogo y operaciones transaccionales de circulación. */
final class LoanRepository
{
    public function __construct(private PDO $db) {}

    /** Busca copias por título o por códigos de libro y ejemplar. */
    public function searchCopies(string $term): array
    {
        $sql = "SELECT e.id, e.codigo AS codigo_ejemplar, e.estado,
                       l.id AS libro_id, l.codigo AS codigo_libro, l.titulo, l.autor
                FROM ejemplares e JOIN libros l ON l.id=e.libro_id
                WHERE (:term='' OR l.titulo LIKE :title OR l.codigo LIKE :code OR e.codigo LIKE :copy)
                ORDER BY l.titulo,e.codigo";
        $stmt = $this->db->prepare($sql);
        $like = '%' . $term . '%';
        $stmt->execute(['term'=>$term,'title'=>$like,'code'=>$like,'copy'=>$like]);
        return $stmt->fetchAll();
    }

    /** Registra un libro y genera la cantidad solicitada de copias. */
    public function createBook(string $code, string $title, string $author, int $copies): int
    {
        $this->db->beginTransaction();
        try {
            $stmt=$this->db->prepare('INSERT INTO libros (codigo,titulo,autor) VALUES (:codigo,:titulo,:autor)');
            $stmt->execute(['codigo'=>$code,'titulo'=>$title,'autor'=>$author]);
            $bookId=(int)$this->db->lastInsertId();
            $copyStmt=$this->db->prepare("INSERT INTO ejemplares (libro_id,codigo,estado) VALUES (:libro,:codigo,'disponible')");
            for ($i=1; $i <= $copies; $i++) {
                $copyStmt->execute(['libro'=>$bookId,'codigo'=>sprintf('%s-%02d',$code,$i)]);
            }
            $this->db->commit();
            return $bookId;
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($e->getCode()==='23000') throw new DomainException('El código del libro o de una copia ya existe.');
            throw $e;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** Elimina libro y copias solo si nunca formaron parte de un préstamo. */
    public function deleteBook(int $bookId): void
    {
        $this->db->beginTransaction();
        try {
            $stmt=$this->db->prepare('SELECT id FROM libros WHERE id=:id FOR UPDATE');
            $stmt->execute(['id'=>$bookId]);
            if (!$stmt->fetch()) throw new DomainException('El libro no existe.');
            $stmt=$this->db->prepare('SELECT COUNT(*) FROM prestamos p JOIN ejemplares e ON e.id=p.ejemplar_id WHERE e.libro_id=:id');
            $stmt->execute(['id'=>$bookId]);
            if ((int)$stmt->fetchColumn()>0) throw new DomainException('No se puede borrar: el libro tiene historial de préstamos.');
            $this->db->prepare('DELETE FROM ejemplares WHERE libro_id=:id')->execute(['id'=>$bookId]);
            $this->db->prepare('DELETE FROM libros WHERE id=:id')->execute(['id'=>$bookId]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** Lista préstamos activos; el cliente queda limitado por su socio_id. */
    public function activeLoans(?int $memberId=null): array
    {
        $sql="SELECT p.id,p.fecha_entrega,p.fecha_vencimiento,p.estado,s.codigo AS codigo_socio,
                     CONCAT(s.nombres,' ',s.apellidos) AS socio,e.codigo AS codigo_ejemplar,l.titulo
              FROM prestamos p JOIN socios s ON s.id=p.socio_id JOIN ejemplares e ON e.id=p.ejemplar_id
              JOIN libros l ON l.id=e.libro_id WHERE p.estado='activo'";
        $params=[];
        if ($memberId!==null) { $sql.=' AND p.socio_id=:socio'; $params['socio']=$memberId; }
        $sql.=' ORDER BY p.fecha_vencimiento ASC';
        $stmt=$this->db->prepare($sql); $stmt->execute($params); return $stmt->fetchAll();
    }

    /** Toma una copia disponible y guarda préstamo, estado y auditoría en una transacción. */
    public function createLoan(int $memberId,int $copyId,string $due,int $userId,bool $customerRequest=false,int $days=0): int
    {
        $this->db->beginTransaction();
        try {
            $stmt=$this->db->prepare('SELECT id,estado FROM ejemplares WHERE id=:id FOR UPDATE');
            $stmt->execute(['id'=>$copyId]); $copy=$stmt->fetch();
            if (!$copy || $copy['estado']!=='disponible') throw new DomainException('El ejemplar no existe o ya está prestado.');
            $today=date('Y-m-d');
            if ($due<=$today) throw new InvalidArgumentException('La fecha de devolución debe ser futura.');
            $stmt=$this->db->prepare('SELECT id FROM socios WHERE id=:id AND activo=1');
            $stmt->execute(['id'=>$memberId]);
            if (!$stmt->fetch()) throw new InvalidArgumentException('La cuenta de cliente no tiene un socio activo asociado.');
            $stmt=$this->db->prepare("INSERT INTO prestamos (socio_id,ejemplar_id,fecha_entrega,fecha_vencimiento,estado,registrado_por) VALUES (:socio,:ejemplar,:entrega,:vence,'activo',:usuario)");
            $stmt->execute(['socio'=>$memberId,'ejemplar'=>$copyId,'entrega'=>$today,'vence'=>$due,'usuario'=>$userId]);
            $id=(int)$this->db->lastInsertId();
            $this->db->prepare("UPDATE ejemplares SET estado='prestado' WHERE id=:id")->execute(['id'=>$copyId]);
            $this->db->prepare("INSERT INTO movimientos (prestamo_id,usuario_id,tipo,detalle) VALUES (:p,:u,'prestamo','Préstamo solicitado por el cliente')")->execute(['p'=>$id,'u'=>$userId]);
            if ($customerRequest) {
                $stmt=$this->db->prepare('SELECT nombre FROM usuarios WHERE id=:id');
                $stmt->execute(['id'=>$userId]);
                $customerName=(string)$stmt->fetchColumn();
                $stmt=$this->db->prepare('SELECT l.titulo,e.codigo FROM ejemplares e JOIN libros l ON l.id=e.libro_id WHERE e.id=:id');
                $stmt->execute(['id'=>$copyId]);
                $copyInfo=$stmt->fetch();
                $notification=$this->db->prepare('INSERT INTO notificaciones (usuario_id,prestamo_id,titulo,mensaje) VALUES (:usuario,:prestamo,:titulo,:mensaje)');
                $notification->execute(['usuario'=>$userId,'prestamo'=>$id,'titulo'=>'Solicitud registrada','mensaje'=>sprintf('Tu solicitud de “%s” fue registrada por %d días. Fecha de devolución: %s.', $copyInfo['titulo'], $days, $due)]);
                $admins=$this->db->query("SELECT id FROM usuarios WHERE rol='admin' AND activo=1")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($admins as $adminId) {
                    $notification->execute(['usuario'=>(int)$adminId,'prestamo'=>$id,'titulo'=>'Nueva solicitud de préstamo','mensaje'=>sprintf('%s solicitó “%s” (%s) por %d días. Vence el %s.', $customerName, $copyInfo['titulo'], $copyInfo['codigo'], $days, $due)]);
                }
            }
            $this->db->commit(); return $id;
        } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    /** Cierra un préstamo activo, libera la copia y conserva el movimiento. */
    public function returnLoan(int $loanId,int $userId): void
    {
        $this->db->beginTransaction();
        try {
            $stmt=$this->db->prepare('SELECT id,ejemplar_id,estado FROM prestamos WHERE id=:id FOR UPDATE');
            $stmt->execute(['id'=>$loanId]); $loan=$stmt->fetch();
            if (!$loan || $loan['estado']!=='activo') throw new DomainException('El préstamo no existe o ya fue devuelto.');
            $this->db->prepare("UPDATE prestamos SET estado='devuelto',fecha_devolucion=:fecha WHERE id=:id")->execute(['fecha'=>date('Y-m-d'),'id'=>$loanId]);
            $this->db->prepare("UPDATE ejemplares SET estado='disponible' WHERE id=:id")->execute(['id'=>$loan['ejemplar_id']]);
            $this->db->prepare("INSERT INTO movimientos (prestamo_id,usuario_id,tipo,detalle) VALUES (:p,:u,'devolucion','Devolución registrada por administrador')")->execute(['p'=>$loanId,'u'=>$userId]);
            $this->db->commit();
        } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    /** Consulta historial completo para el panel administrativo. */
    public function history(): array
    {
        return $this->db->query("SELECT p.id,p.fecha_entrega,p.fecha_vencimiento,p.fecha_devolucion,p.estado,CONCAT(s.nombres,' ',s.apellidos) AS socio,e.codigo AS codigo_ejemplar,l.titulo FROM prestamos p JOIN socios s ON s.id=p.socio_id JOIN ejemplares e ON e.id=p.ejemplar_id JOIN libros l ON l.id=e.libro_id ORDER BY p.id DESC")->fetchAll();
    }

    /** Lista socios activos para tareas administrativas. */
    public function members(): array
    {
        return $this->db->query("SELECT id,codigo,CONCAT(nombres,' ',apellidos) AS nombre FROM socios WHERE activo=1 ORDER BY apellidos")->fetchAll();
    }

    public function notificationsForUser(int $userId): array
    {
        $stmt=$this->db->prepare('SELECT id,prestamo_id,titulo,mensaje,leida,creado_en FROM notificaciones WHERE usuario_id=:usuario ORDER BY creado_en DESC,id DESC LIMIT 30');
        $stmt->execute(['usuario'=>$userId]);
        return $stmt->fetchAll();
    }

    public function unreadNotificationCount(int $userId): int
    {
        $stmt=$this->db->prepare('SELECT COUNT(*) FROM notificaciones WHERE usuario_id=:usuario AND leida=0');
        $stmt->execute(['usuario'=>$userId]);
        return (int)$stmt->fetchColumn();
    }

    public function markNotificationsRead(int $userId): void
    {
        $stmt=$this->db->prepare('UPDATE notificaciones SET leida=1 WHERE usuario_id=:usuario AND leida=0');
        $stmt->execute(['usuario'=>$userId]);
    }
}
