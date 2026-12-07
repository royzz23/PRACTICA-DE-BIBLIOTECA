import { useEffect, useMemo, useRef, useState } from 'react';
import { useForm } from 'react-hook-form';
import toast, { Toaster } from 'react-hot-toast';
import {
  ArrowDownRight, ArrowRight, Bell, BookOpen, BookPlus, Check, CheckCheck, ChevronRight,
  Clock3, FileText, History, LibraryBig, LogOut, PackageCheck, RotateCcw,
  Search, ShieldCheck, Trash2, UserRound, Users,
} from 'lucide-react';
import { request } from './api';

const dateAfterDays = (days) => {
  const date = new Date();
  date.setDate(date.getDate() + days);
  return date.toISOString().slice(0, 10);
};

/** Interfaz principal: catálogo, circulación de ejemplares y vista por rol. */
export default function App() {
  const [user, setUser] = useState(null);
  const [copies, setCopies] = useState([]);
  const [members, setMembers] = useState([]);
  const [loans, setLoans] = useState([]);
  const [history, setHistory] = useState([]);
  const [query, setQuery] = useState('');
  const [tab, setTab] = useState('catalogo');
  const [busy, setBusy] = useState(false);
  const [notifications, setNotifications] = useState([]);
  const [unreadCount, setUnreadCount] = useState(0);
  const [notificationOpen, setNotificationOpen] = useState(false);
  const [selectedCopy, setSelectedCopy] = useState(null);
  const [borrowDays, setBorrowDays] = useState(14);
  const notificationIds = useRef(null);
  const isAdmin = user?.rol === 'admin';

  const loginForm = useForm({ defaultValues: { correo: 'admin@demo.test', password: 'Admin123!' } });
  const bookForm = useForm({ defaultValues: { codigo: '', titulo: '', autor: '', copias: 1 } });
  const loanForm = useForm({ defaultValues: { socio_id: '', ejemplar_id: '', fecha_vencimiento: dateAfterDays(14) } });

  const books = useMemo(() => [...new Map(copies.map((copy) => [copy.libro_id, copy])).values()], [copies]);
  const availableCopies = useMemo(() => copies.filter((copy) => copy.estado === 'disponible'), [copies]);
  const availableCount = availableCopies.length;

  async function loadData(currentUser = user) {
    if (!currentUser) return;
    const [copyResult, loanResult] = await Promise.all([request('/copies'), request('/loans/active')]);
    setCopies(copyResult.items);
    setLoans(loanResult.items);
    if (currentUser.rol === 'admin') {
      const [memberResult, historyResult] = await Promise.all([request('/members'), request('/loans/history')]);
      setMembers(memberResult.items);
      setHistory(historyResult.items);
    }
  }

  async function loadNotifications(showNew = false) {
    const result = await request('/notifications');
    const ids = new Set(result.items.map((item) => Number(item.id)));
    if (showNew && notificationIds.current) {
      result.items.filter((item) => !notificationIds.current.has(Number(item.id))).forEach((item) => toast(item.titulo, { icon: '🔔' }));
    }
    notificationIds.current = ids;
    setNotifications(result.items);
    setUnreadCount(result.unread);
  }

  useEffect(() => {
    request('/me').then(async ({ user: activeUser }) => {
      if (activeUser) {
        setUser(activeUser);
        await loadData(activeUser);
      }
    }).catch(() => {});
  }, []);

  useEffect(() => {
    if (!user) { notificationIds.current = null; return undefined; }
    loadNotifications().catch(() => {});
    const timer = window.setInterval(() => loadNotifications(true).catch(() => {}), 20000);
    return () => window.clearInterval(timer);
  }, [user?.id]);

  async function onLogin(values) {
    setBusy(true);
    try {
      const result = await request('/login', { method: 'POST', body: JSON.stringify(values) });
      setUser(result.user);
      await loadData(result.user);
      toast.success(`Bienvenido, ${result.user.nombre}`);
    } catch (error) {
      toast.error(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function searchCopies(event) {
    event?.preventDefault();
    try {
      const result = await request(`/copies?q=${encodeURIComponent(query)}`);
      setCopies(result.items);
    } catch (error) {
      toast.error(error.message);
    }
  }

  async function onAddBook(values) {
    setBusy(true);
    try {
      const result = await request('/books', { method: 'POST', body: JSON.stringify(values) });
      toast.success(result.message);
      bookForm.reset({ codigo: '', titulo: '', autor: '', copias: 1 });
      await loadData();
    } catch (error) {
      toast.error(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function onCreateLoan(values) {
    setBusy(true);
    try {
      const result = await request('/loans', { method: 'POST', body: JSON.stringify(values) });
      toast.success(result.message);
      loanForm.reset({ socio_id: '', ejemplar_id: '', fecha_vencimiento: dateAfterDays(14) });
      await loadData();
    } catch (error) {
      toast.error(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function borrowCopy(event) {
    event.preventDefault();
    if (!selectedCopy) return;
    setBusy(true);
    try {
      const result = await request('/loans', { method: 'POST', body: JSON.stringify({ ejemplar_id: selectedCopy.id, dias: Number(borrowDays) }) });
      toast.success(result.message);
      setSelectedCopy(null);
      await loadData();
      await loadNotifications();
    } catch (error) {
      toast.error(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function markNotificationsRead() {
    if (!unreadCount) return;
    try {
      await request('/notifications/read', { method: 'POST', body: '{}' });
      await loadNotifications();
    } catch (error) { toast.error(error.message); }
  }

  async function deleteBook(bookId) {
    if (!window.confirm('¿Eliminar este libro? Los libros con historial de préstamos se conservan.')) return;
    try {
      const result = await request(`/books/${bookId}`, { method: 'DELETE' });
      toast.success(result.message);
      await loadData();
    } catch (error) {
      toast.error(error.message);
    }
  }

  async function returnLoan(loanId) {
    try {
      const result = await request(`/loans/${loanId}/return`, { method: 'POST', body: '{}' });
      toast.success(result.message);
      await loadData();
    } catch (error) {
      toast.error(error.message);
    }
  }

  async function logout() {
    await request('/logout', { method: 'POST', body: '{}' });
    setUser(null);
    setCopies([]);
    setLoans([]);
    setHistory([]);
    setTab('catalogo');
  }

  if (!user) {
    return <main className="login-shell">
      <Toaster position="top-right" />
      <section className="login-card">
        <div className="login-logo"><LibraryBig size={28} /></div>
        <p className="eyebrow">BIBLIOTECA ROY ORDOÑEZ</p>
        <h1>Lecturas que<br /><span>te acompañan.</span></h1>
        <p className="login-copy">Ingresa para explorar el catálogo y gestionar préstamos.</p>
        <form onSubmit={loginForm.handleSubmit(onLogin)} className="login-form">
          <label>Correo electrónico<input type="email" autoComplete="username" {...loginForm.register('correo', { required: 'Ingresa tu correo.' })} /></label>
          {loginForm.formState.errors.correo && <small className="field-error">{loginForm.formState.errors.correo.message}</small>}
          <label>Contraseña<input type="password" autoComplete="current-password" {...loginForm.register('password', { required: 'Ingresa tu contraseña.' })} /></label>
          {loginForm.formState.errors.password && <small className="field-error">{loginForm.formState.errors.password.message}</small>}
          <button className="primary full" disabled={busy}>{busy ? 'Ingresando…' : <>Entrar <ArrowRight size={17} /></>}</button>
        </form>
        <div className="login-demo"><ShieldCheck size={16} /><span><strong>Administrador</strong> admin@demo.test · Admin123!<br /><strong>Cliente</strong> cliente@demo.test · Cliente123!</span></div>
      </section>
    </main>;
  }

  return <div className="app-shell">
    <Toaster position="top-right" toastOptions={{ duration: 3500 }} />
    <aside className="sidebar">
      <div className="brand"><span className="brand-mark"><LibraryBig size={21} /></span><div><strong>Biblioteca</strong><small>Roy Ordoñez</small></div></div>
      <p className="side-label">ESPACIO DE TRABAJO</p>
      <button className={`nav ${tab === 'catalogo' ? 'active' : ''}`} onClick={() => setTab('catalogo')}><BookOpen size={18} /><span>Catálogo</span><ChevronRight size={15} /></button>
      <button className={`nav ${tab === 'prestamos' ? 'active' : ''}`} onClick={() => setTab('prestamos')}><PackageCheck size={18} /><span>{isAdmin ? 'Préstamos activos' : 'Mis préstamos'}</span><ChevronRight size={15} /></button>
      {isAdmin && <button className={`nav ${tab === 'historial' ? 'active' : ''}`} onClick={() => setTab('historial')}><History size={18} /><span>Historial</span><ChevronRight size={15} /></button>}
      <div className="sidebar-note"><ShieldCheck size={17} /><span>{isAdmin ? 'Panel de administración' : 'Tu espacio de lectura'}</span></div>
      <div className="sidebar-bottom"><div className="account-avatar"><UserRound size={18} /></div><div className="account-info"><strong>{user.nombre}</strong><small>{isAdmin ? 'Administrador' : 'Cliente'}</small></div><button className="icon-button logout-icon" onClick={logout} aria-label="Cerrar sesión" title="Cerrar sesión"><LogOut size={17} /></button></div>
    </aside>

    <main className="main-content">
      <header className="topbar"><div><p className="eyebrow">{isAdmin ? 'GESTIÓN DE BIBLIOTECA' : 'BIENVENIDO A LA BIBLIOTECA'}</p><h1>{tab === 'catalogo' ? 'Catálogo de libros' : tab === 'prestamos' ? (isAdmin ? 'Préstamos activos' : 'Mis préstamos') : 'Registro de préstamos'}</h1></div><div className="topbar-actions"><div className="notification-wrap"><button className={`notification-trigger ${notificationOpen ? 'selected' : ''}`} aria-label="Ver notificaciones" aria-expanded={notificationOpen} onClick={() => { setNotificationOpen((open) => !open); loadNotifications().catch(() => {}); }}><Bell size={18} />{unreadCount > 0 && <span className="notification-badge">{unreadCount > 9 ? '9+' : unreadCount}</span>}</button>{notificationOpen && <section className="notification-popover"><div className="notification-heading"><div><strong>Notificaciones</strong><small>{unreadCount ? `${unreadCount} sin leer` : 'Estás al día'}</small></div><button onClick={markNotificationsRead} disabled={!unreadCount} aria-label="Marcar todas como leídas" title="Marcar todas como leídas"><CheckCheck size={17} /></button></div><div className="notification-list">{notifications.map((item) => <article className={`notification-item ${Number(item.leida) ? '' : 'unread'}`} key={item.id}><span className="notification-dot" /><div><strong>{item.titulo}</strong><p>{item.mensaje}</p><small>{item.creado_en}</small></div></article>)}{!notifications.length && <p className="notification-empty">Aquí aparecerán las novedades de tus préstamos.</p>}</div></section>}</div><div className="topbar-user"><span className="online-dot" /> Sistema en línea <span className="topbar-divider" /><span>{user.nombre}</span></div></div></header>

      {tab === 'catalogo' && <>
        <section className="welcome-banner"><div><span className="banner-kicker">{isAdmin ? 'ADMINISTRACIÓN' : 'DESCUBRE TU PRÓXIMA LECTURA'}</span><h2>{isAdmin ? 'Mantén el catálogo al día.' : 'Una nueva historia te espera.'}</h2><p>{isAdmin ? 'Agrega libros y controla cada ejemplar de la colección.' : 'Busca un libro, revisa su disponibilidad y solicítalo en unos pasos.'}</p></div><div className="banner-art"><BookOpen size={76} strokeWidth={1.1} /><ArrowDownRight size={26} /></div></section>
        <section className="stats-grid"><article className="stat-card"><span className="stat-icon"><BookOpen size={18} /></span><span className="stat-label">Títulos encontrados</span><strong>{books.length}</strong><small>En este catálogo</small></article><article className="stat-card"><span className="stat-icon mint"><Check size={18} /></span><span className="stat-label">Copias disponibles</span><strong>{availableCount}</strong><small>Listas para préstamo</small></article><article className="stat-card"><span className="stat-icon amber"><Clock3 size={18} /></span><span className="stat-label">Préstamos activos</span><strong>{loans.length}</strong><small>{isAdmin ? 'En toda la biblioteca' : 'En tu cuenta'}</small></article></section>

        {isAdmin && <section className="panel add-panel"><div className="section-heading"><div className="section-icon"><BookPlus size={19} /></div><div><h2>Agregar un libro</h2><p>Ingresa los datos y la cantidad de ejemplares.</p></div></div><form className="book-form" onSubmit={bookForm.handleSubmit(onAddBook)}><label>Código<input placeholder="ROY-100" {...bookForm.register('codigo', { required: 'Código obligatorio', pattern: { value: /^[A-Za-z0-9-]{2,20}$/, message: 'Usa 2 a 20 letras, números o guiones' } })} />{bookForm.formState.errors.codigo && <small className="field-error">{bookForm.formState.errors.codigo.message}</small>}</label><label>Título<input placeholder="Nombre del libro" {...bookForm.register('titulo', { required: 'Título obligatorio' })} /></label><label>Autor<input placeholder="Nombre del autor" {...bookForm.register('autor', { required: 'Autor obligatorio' })} /></label><label>Copias<input type="number" min="1" max="50" {...bookForm.register('copias', { required: true, valueAsNumber: true, min: 1, max: 50 })} /></label><button className="primary" disabled={busy}><BookPlus size={16} /> Guardar libro</button></form></section>}

        <section className="panel catalog-panel"><div className="section-heading catalog-heading"><div><div className="section-icon"><Search size={19} /></div></div><div className="heading-copy"><h2>Explorar colección</h2><p>Busca por título o código y consulta las copias disponibles.</p></div><form className="search-form" onSubmit={searchCopies}><Search size={17} /><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Buscar libros…" /><button className="search-submit">Buscar</button></form></div><div className="catalog-list">{books.map((book) => { const group = copies.filter((copy) => copy.libro_id === book.libro_id); const free = group.filter((copy) => copy.estado === 'disponible'); return <article className="book-row" key={book.libro_id}><div className="book-cover"><BookOpen size={25} /></div><div className="book-info"><span className="book-code">{book.codigo_libro}</span><h3>{book.titulo}</h3><p>{book.autor}</p><small>{group.length} ejemplar{group.length === 1 ? '' : 'es'} · {group.map((copy) => copy.codigo_ejemplar).join(', ')}</small></div><div className="availability"><span className={`availability-dot ${free.length ? '' : 'unavailable'}`} />{free.length} de {group.length} disponibles</div>{isAdmin ? <button className="outline-danger" onClick={() => deleteBook(book.libro_id)}><Trash2 size={15} /> Eliminar</button> : <button className="borrow-button" disabled={!free.length || busy} onClick={() => { setSelectedCopy(free[0]); setBorrowDays(14); }}>{free.length ? <>Solicitar <ArrowRight size={16} /></> : 'Agotado'}</button>}</article>; })}{!books.length && <div className="empty-state"><BookOpen size={28} /><strong>No encontramos libros</strong><span>Prueba con otro título o código.</span></div>}</div></section>
      </>}

      {tab === 'prestamos' && <>
        {isAdmin && <section className="panel add-panel"><div className="section-heading"><div className="section-icon"><PackageCheck size={19} /></div><div><h2>Registrar préstamo</h2><p>Asigna una copia disponible a un socio e indica la fecha de vencimiento.</p></div></div><form className="book-form loan-form" onSubmit={loanForm.handleSubmit(onCreateLoan)}><label>Socio<select {...loanForm.register('socio_id', { required: 'Selecciona un socio' })}><option value="">Selecciona socio</option>{members.map((member) => <option value={member.id} key={member.id}>{member.codigo} · {member.nombre}</option>)}</select></label><label>Ejemplar<select {...loanForm.register('ejemplar_id', { required: 'Selecciona ejemplar' })}><option value="">Selecciona copia</option>{availableCopies.map((copy) => <option value={copy.id} key={copy.id}>{copy.codigo_ejemplar} · {copy.titulo}</option>)}</select></label><label>Vence el<input type="date" min={dateAfterDays(1)} {...loanForm.register('fecha_vencimiento', { required: true, validate: (value) => value > dateAfterDays(0) || 'Debe ser posterior a la entrega' })} /></label><button className="primary" disabled={busy || !availableCopies.length}><PackageCheck size={16} /> Registrar préstamo</button></form></section>}
        <section className="panel"><div className="section-heading"><div className="section-icon"><Clock3 size={19} /></div><div><h2>{isAdmin ? 'Todos los préstamos activos' : 'Tus préstamos activos'}</h2><p>Consulta las fechas de entrega y vencimiento.</p></div></div><div className="table-wrap"><table><thead><tr><th>Préstamo</th>{isAdmin && <th>Socio</th>}<th>Ejemplar y título</th><th>Entrega</th><th>Vencimiento</th>{isAdmin && <th>Acción</th>}</tr></thead><tbody>{loans.map((loan) => <tr key={loan.id}><td><span className="id-pill">#{loan.id}</span></td>{isAdmin && <td><strong>{loan.socio}</strong><small>{loan.codigo_socio}</small></td>}<td><strong>{loan.codigo_ejemplar}</strong><small>{loan.titulo}</small></td><td>{loan.fecha_entrega}</td><td><span className="due-date"><Clock3 size={14} />{loan.fecha_vencimiento}</span></td>{isAdmin && <td><button className="return-button" onClick={() => returnLoan(loan.id)}><RotateCcw size={14} /> Recibir devolución</button></td>}</tr>)}{!loans.length && <tr><td colSpan={isAdmin ? 6 : 4} className="empty-cell">No hay préstamos activos.</td></tr>}</tbody></table></div></section>
      </>}

      {tab === 'historial' && isAdmin && <section className="panel"><div className="section-heading"><div className="section-icon"><History size={19} /></div><div><h2>Historial de préstamos</h2><p>Los préstamos cerrados permanecen registrados.</p></div><span className="record-count"><FileText size={15} /> {history.length} registros</span></div><div className="table-wrap"><table><thead><tr><th>ID</th><th>Socio</th><th>Ejemplar</th><th>Entrega</th><th>Vencimiento</th><th>Devolución</th><th>Estado</th></tr></thead><tbody>{history.map((item) => <tr key={item.id}><td><span className="id-pill">#{item.id}</span></td><td>{item.socio}</td><td><strong>{item.codigo_ejemplar}</strong><small>{item.titulo}</small></td><td>{item.fecha_entrega}</td><td>{item.fecha_vencimiento}</td><td>{item.fecha_devolucion || 'Pendiente'}</td><td><span className={`status ${item.estado}`}>{item.estado}</span></td></tr>)}{!history.length && <tr><td colSpan="7" className="empty-cell">Aún no hay registros.</td></tr>}</tbody></table></div></section>}
      <footer><span>Biblioteca Roy Ordoñez</span><span><Users size={14} /> Circulación y catálogo</span></footer>
    </main>
    {selectedCopy && <div className="modal-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget) setSelectedCopy(null); }}><section className="borrow-modal" role="dialog" aria-modal="true" aria-labelledby="borrow-title"><div className="modal-icon"><BookOpen size={22} /></div><button className="modal-close" aria-label="Cerrar" onClick={() => setSelectedCopy(null)}>×</button><p className="eyebrow">SOLICITUD DE PRÉSTAMO</p><h2 id="borrow-title">{selectedCopy.titulo}</h2><p className="modal-copy">Ejemplar <strong>{selectedCopy.codigo_ejemplar}</strong> · Elige durante cuántos días necesitas el libro.</p><form onSubmit={borrowCopy}><label className="days-label">Duración del préstamo<div className="days-input"><input type="number" min="1" max="60" value={borrowDays} onChange={(event) => setBorrowDays(event.target.value)} required /><span>días</span></div></label><small className="modal-hint">Puedes solicitarlo entre 1 y 60 días. La fecha de devolución se calculará al confirmar.</small><button className="primary full" disabled={busy || Number(borrowDays) < 1 || Number(borrowDays) > 60}>{busy ? 'Enviando solicitud…' : <>Confirmar solicitud <ArrowRight size={16} /></>}</button></form></section></div>}
  </div>;
}


