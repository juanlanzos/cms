<?php
declare(strict_types=1);
/** Entrada al panel: crear el primer admin, iniciar sesion y el editor. */
require __DIR__ . '/lib.php';

cms_session();
$error  = '';
$hayUsuarios = (bool) cms_users();
$action = (string) ($_POST['action'] ?? '');

if ($action !== '' && !hash_equals(cms_csrf(), (string) ($_POST['csrf'] ?? ''))) {
    $error = 'La sesión venció, probá de nuevo.';
    $action = '';
}

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    header('Location: ./');
    exit;
}

if ($action === 'setup' && !$hayUsuarios) {
    $code = (string) cms_config()['setup_code'];
    $n = strtolower(trim((string) ($_POST['username'] ?? '')));
    $p = (string) ($_POST['password'] ?? '');
    if ($code === '' || !hash_equals($code, (string) ($_POST['code'] ?? ''))) $error = 'La clave de instalación no coincide con la de cms/config.php.';
    elseif (!preg_match('/^[a-z0-9._\-]{3,30}$/', $n)) $error = 'Usuario: de 3 a 30 letras o números.';
    elseif (strlen($p) < 8) $error = 'La contraseña tiene que tener 8 caracteres o más.';
    else {
        cms_save_users([$n => ['hash' => password_hash($p, PASSWORD_DEFAULT), 'role' => 'super']]);
        cms_login($n, $p);
        cms_scan(); /* primer escaneo automatico */
        header('Location: ./');
        exit;
    }
}

if ($action === 'login') {
    if (cms_login(strtolower(trim((string) ($_POST['username'] ?? ''))), (string) ($_POST['password'] ?? ''))) {
        header('Location: ./');
        exit;
    }
    $error = 'Usuario o contraseña incorrectos.';
}

$user = cms_user();
$csrf = cms_csrf();
$e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>CMS · <?= $e(cms_config()['site_name']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="assets/admin.css?v=22">
</head>
<body>
<?php if (!$user): ?>
  <div class="login-wrap">
    <form class="login" method="post" autocomplete="on">
      <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
      <h1><?= $e(cms_config()['site_name']) ?></h1>
      <?php if (!$hayUsuarios): ?>
        <p class="sub">Primera vez: creá el <b>admin principal</b>.</p>
        <?php if (cms_config()['setup_code'] === ''): ?>
          <p class="error">Para empezar, abrí <code>cms/config.php</code> y escribí una clave en <code>setup_code</code>. Después recargá esta página.</p>
        <?php else: ?>
          <?php if ($error): ?><p class="error"><?= $e($error) ?></p><?php endif; ?>
          <input type="hidden" name="action" value="setup">
          <label for="fCode">Clave de instalación (la de config.php)</label>
          <input type="password" id="fCode" name="code" required>
          <label for="fUser1">Tu usuario</label>
          <input type="text" id="fUser1" name="username" required autocomplete="username">
          <label for="fPass1">Tu contraseña (8 o más)</label>
          <input type="password" id="fPass1" name="password" required minlength="8" autocomplete="new-password">
          <button class="btn primary" type="submit">Crear y entrar</button>
        <?php endif; ?>
      <?php else: ?>
        <p class="sub">Panel de contenidos</p>
        <?php if ($error): ?><p class="error"><?= $e($error) ?></p><?php endif; ?>
        <input type="hidden" name="action" value="login">
        <label for="fUser">Usuario</label>
        <input type="text" id="fUser" name="username" required autofocus autocomplete="username">
        <label for="fPass">Contraseña</label>
        <input type="password" id="fPass" name="password" required autocomplete="current-password">
        <button class="btn primary" type="submit">Entrar</button>
      <?php endif; ?>
    </form>
  </div>
<?php else: ?>
  <div id="app" class="panel" data-csrf="<?= $e($csrf) ?>">
    <header class="pcab">
      <div class="pcab-titulo">
        <span class="pcab-ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v14H4zM4 9h16M9 9v10"/></svg></span>
        <div>
          <h1>Panel de administración <span class="pbadge">Admin</span></h1>
          <p><?= $e(cms_config()['site_name']) ?> · <?= $e($user['username']) ?><?= $user['role'] === 'super' ? ' (dueño)' : '' ?></p>
        </div>
      </div>
      <div class="pcab-acciones">
<?php if (!empty($_SESSION['desde_central']) || !empty(cms_users()[$_SESSION['user'] ?? '']['central'])): ?>
        <a class="pbtn" href="<?= $e(rtrim((string) (cms_config()['central_url'] ?? 'https://sites-control.habi.ar'), '/')) ?>/" title="Volver al centro de control de todos los sitios">← Site Control</a>
<?php endif; ?>
        <a class="pbtn" href="../" target="_blank" rel="noopener" title="Ver el sitio en otra pestaña">Ver sitio</a>
        <form method="post"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><button class="pbtn salir" name="action" value="logout">Cerrar sesión</button></form>
      </div>
    </header>
    <div class="pcuerpo">
      <nav class="pmenu" id="pmenu" aria-label="Secciones del panel"></nav>
      <section class="psec" id="psec">
    <header class="top">
      <span class="brand"></span>
      <label class="pagepicker" title="Elegí qué página editar">📄 <select id="pageSel" aria-label="Página"></select></label>
      <button class="btn" id="btnModules" title="Encabezado, menú y pie: se editan una vez y elegís en qué páginas se muestran">🧩 Módulos</button>
      <button class="btn add" id="btnAdd" title="Agregar un bloque: slider, logos, texto, galería o una sección de otra página">＋ Agregar</button>
      <button class="btn" id="btnSections" title="Agregar, sacar, duplicar y ordenar las secciones de esta página">🧱 Secciones</button>
      <button class="btn" id="btnNav" title="Estructura de la página: todas las partes, una adentro de otra">☰ Estructura</button>
      <span class="spacer"></span>
      <?php if ($user['role'] === 'super'): ?>
        <div class="seg" id="modeSeg" title="Qué estás haciendo">
          <button data-mode="super" class="on" title="Elegís qué partes puede cambiar el cliente">🛠 Qué se edita</button>
          <button data-mode="editor" title="Cambiás textos, fotos y links como lo haría el cliente">✏️ Editar</button>
        </div>
      <?php endif; ?>
      <div class="seg" id="devSeg" title="Cómo se ve">
        <button data-dev="d" class="on" title="Computadora">🖥</button>
        <button data-dev="t" title="Tablet (hasta 1024 px): tamaños, espacios y colores propios">▭</button>
        <button data-dev="m" title="Celular">📱</button>
      </div>
      <span class="spacer"></span>
      <button class="btn icon" id="btnClean" title="Vista limpia: la página como la ve un visitante, sin marcas de edición">👁</button>
      <a class="btn icon" id="btnView" target="_blank" rel="noopener" title="Ver la página publicada en otra pestaña">↗</a>
      <button class="btn icon" id="btnUndo" title="Deshacer (Ctrl+Z)" disabled>↶</button>
      <button class="btn icon" id="btnRedo" title="Rehacer (Ctrl+Y)" disabled>↷</button>
      <button class="btn publish" id="btnPublish" title="Publicar los cambios en el sitio (Ctrl+S)" disabled>Publicar</button>
    </header>
    <main class="work">
      <div class="stage"><iframe id="frame" name="frame" title="Página"></iframe></div>
      <aside class="side" id="side"></aside>
    </main>
      </section>
    </div>
    <div class="toast" id="toast"></div>
  </div>
  <script src="assets/admin.js?v=36"></script>
<?php endif; ?>
</body>
</html>
