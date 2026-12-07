<?php
declare(strict_types=1);

/** Valida permisos y convierte acciones del catálogo en respuestas HTTP. */
final class LoanController
{
    public function __construct(private LoanRepository $repository) {}
    public function search(): never { Auth::requireLogin(); Response::json(['items'=>$this->repository->searchCopies(trim((string)($_GET['q']??'')))]); }
    public function members(): never { Auth::requireRole('admin'); Response::json(['items'=>$this->repository->members()]); }

    public function active(): never
    {
        $user=Auth::requireLogin();
        $memberId=$user['rol']==='cliente' ? (int)$user['socio_id'] : null;
        Response::json(['items'=>$this->repository->activeLoans($memberId)]);
    }

    public function notifications(): never
    {
        $user=Auth::requireLogin();
        $userId=(int)$user['id'];
        Response::json(['items'=>$this->repository->notificationsForUser($userId),'unread'=>$this->repository->unreadNotificationCount($userId)]);
    }

    public function markNotificationsRead(): never
    {
        $user=Auth::requireLogin();
        $this->repository->markNotificationsRead((int)$user['id']);
        Response::json(['message'=>'Notificaciones marcadas como leídas.']);
    }

    /** Los clientes eligen el plazo; el servidor calcula y valida el vencimiento. */
    public function create(array $data): never
    {
        $user=Auth::requireRole('admin','cliente');
        $copy=filter_var($data['ejemplar_id']??null,FILTER_VALIDATE_INT);
        $member=$user['rol']==='cliente' ? (int)$user['socio_id'] : filter_var($data['socio_id']??null,FILTER_VALIDATE_INT);
        $customerRequest=$user['rol']==='cliente';
        $days=$customerRequest ? filter_var($data['dias']??null,FILTER_VALIDATE_INT) : 0;
        if ($customerRequest && (!$days || $days<1 || $days>60)) Response::json(['error'=>'El plazo debe estar entre 1 y 60 días.'],422);
        $due=$customerRequest ? date('Y-m-d',strtotime('+'.(int)$days.' days')) : (string)($data['fecha_vencimiento']??'');
        $date=DateTime::createFromFormat('Y-m-d',$due);
        if (!$member || !$copy || !$date || $date->format('Y-m-d')!==$due) Response::json(['error'=>'Seleccione una copia disponible y complete los datos.'],422);
        try { $id=$this->repository->createLoan((int)$member,(int)$copy,$due,(int)$user['id'],$customerRequest,(int)$days); Response::json(['message'=>'Préstamo creado. Devuelve el libro antes del '.$due.'.','id'=>$id,'fecha_vencimiento'=>$due],201); }
        catch (InvalidArgumentException|DomainException $e) { Response::json(['error'=>$e->getMessage()],409); }
    }

    public function return(int $id): never
    {
        $user=Auth::requireRole('admin');
        try { $this->repository->returnLoan($id,(int)$user['id']); Response::json(['message'=>'Devolución registrada. La copia está disponible.']); }
        catch (DomainException $e) { Response::json(['error'=>$e->getMessage()],409); }
    }

    public function history(): never { Auth::requireRole('admin'); Response::json(['items'=>$this->repository->history()]); }

    public function createBook(array $data): never
    {
        Auth::requireRole('admin');
        $code=strtoupper(trim((string)($data['codigo']??'')));
        $title=trim((string)($data['titulo']??'')); $author=trim((string)($data['autor']??''));
        $copies=filter_var($data['copias']??1,FILTER_VALIDATE_INT);
        if (!preg_match('/^[A-Z0-9-]{2,20}$/',$code) || $title==='' || $author==='' || !$copies || $copies>50) Response::json(['error'=>'Código, título, autor y entre 1 y 50 copias son obligatorios.'],422);
        try { $id=$this->repository->createBook($code,$title,$author,(int)$copies); Response::json(['message'=>'Libro agregado al catálogo.','id'=>$id],201); }
        catch (DomainException $e) { Response::json(['error'=>$e->getMessage()],409); }
    }

    public function deleteBook(int $id): never
    {
        Auth::requireRole('admin');
        try { $this->repository->deleteBook($id); Response::json(['message'=>'Libro eliminado del catálogo.']); }
        catch (DomainException $e) { Response::json(['error'=>$e->getMessage()],409); }
    }
}
