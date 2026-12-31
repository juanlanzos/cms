<?php
declare(strict_types=1);
/** Entrada al panel: crear el primer admin, iniciar sesion y el editor. */
require __DIR__ . '/lib.php';
require __DIR__ . '/marco.php';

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
    $n = strtolower(trim((string) ($_POST['username'] ?? '')));
    $espera = cms_login_espera($n);
    if ($espera === 0 && cms_login($n, (string) ($_POST['password'] ?? ''))) {
        cms_login_anotar($n, true);
        header('Location: ./');
        exit;
    }
    if ($espera === 0) { cms_login_anotar($n, false); $espera = cms_login_espera($n); }
    $error = $espera > 0
        ? 'Demasiados intentos. Esperá ' . (int) ceil($espera / 60) . ' min y probá de nuevo, o entrá desde Site Control.'
        : 'Usuario o contraseña incorrectos.';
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
<link rel="stylesheet" href="assets/admin.css?v=<?= @filemtime(__DIR__ . '/assets/admin.css') ?>">
<?php if ($user): ?><link rel="stylesheet" href="assets/notas.css?v=<?= @filemtime(__DIR__ . '/assets/notas.css') ?>"><?php endif; ?>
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
    <?= cms_marco_cabecera($user, $csrf) ?>
    <div class="pcuerpo">
      <nav class="pmenu" id="pmenu" aria-label="Secciones del panel"></nav>
      <section class="psec" id="psec">
    <?php $tr = static fn(string $d) => '<svg class="pic" viewBox="0 0 24 24" aria-hidden="true"><path d="' . $d . '"/></svg>'; ?>
    <header class="top">
      <label class="pagepicker" title="Elegí qué página editar"><select id="pageSel" aria-label="Página"></select></label>
      <button class="btn" id="btnModules" title="Encabezado, menú y pie: se editan una vez y elegís en qué páginas se muestran"><?= $tr('M4 5h16v4H4zM4 13h7v6H4zM15 13h5v6h-5z') ?><span>Módulos</span></button>
      <button class="btn add" id="btnAdd" title="Agregar un bloque: slider, logos, texto, galería o una sección de otra página"><?= $tr('M12 5v14M5 12h14') ?><span>Agregar</span></button>
      <button class="btn" id="btnSections" title="Agregar, sacar, duplicar y ordenar las secciones de esta página"><?= $tr('M4 4h16v6H4zM4 14h16v6H4z') ?><span>Secciones</span></button>
      <button class="btn" id="btnNav" title="Estructura de la página: todas las partes, una adentro de otra"><?= $tr('M5 5h6M9 12h6M9 19h6M6.5 5v14H9M6.5 12H9') ?><span>Estructura</span></button>
      <?php if ($user['role'] === 'super'): ?>
        <button class="btn" id="btnMeta" title="Título y descripción para Google, y la foto y el texto al compartir el link"><?= $tr('M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM16 16l4.5 4.5') ?><span>Metadatos</span></button>
      <?php endif; ?>
      <span class="spacer"></span>
      <button class="btn" id="btnDiseno" aria-pressed="false" title="Modo diseño: computadora, tablet y celular a la vez, y mover y agrandar con el mouse"><?= $tr('M3 5h9v14H3zM14 5h4v9h-4zM20 5h2v7h-2z') ?><span>Diseño</span></button>
      <div class="seg" id="devSeg" title="Cómo se ve">
        <button data-dev="d" class="on" title="Computadora"><?= $tr('M3 5h18v11H3zM9 20h6M12 16v4') ?></button>
        <button data-dev="t" title="Tablet (hasta 1024 px): tamaños, espacios y colores propios"><?= $tr('M5 4h14v16H5zM11 17h2') ?></button>
        <button data-dev="m" title="Celular"><?= $tr('M8 3h8v18H8zM11 18h2') ?></button>
      </div>
      <span class="spacer"></span>
      <button class="btn icon" id="btnClean" title="Vista limpia: la página como la ve un visitante, sin marcas de edición"><?= $tr('M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z') ?></button>
      <a class="btn icon" id="btnView" target="_blank" rel="noopener" title="Ver la página publicada en otra pestaña"><?= $tr('M14 4h6v6M20 4l-9 9M18 14v6H4V6h6') ?></a>
      <button class="btn icon" id="btnUndo" title="Deshacer (Ctrl+Z)" disabled><?= $tr('M8 5L4 9l4 4M4 9h10a6 6 0 0 1 0 12h-3') ?></button>
      <button class="btn icon" id="btnRedo" title="Rehacer (Ctrl+Y)" disabled><?= $tr('M16 5l4 4-4 4M20 9H10a6 6 0 0 0 0 12h3') ?></button>
      <button class="btn" id="btnBorrador" title="Guarda los cambios sin publicarlos y te da un link para mostrarlos" hidden>Guardar sin publicar</button>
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
  <script src="assets/tablero.js?v=<?= @filemtime(__DIR__ . '/assets/tablero.js') ?>"></script>
  <script src="assets/medios.js?v=<?= @filemtime(__DIR__ . '/assets/medios.js') ?>"></script>
  <script src="assets/notas.js?v=<?= @filemtime(__DIR__ . '/assets/notas.js') ?>"></script>
  <script src="assets/mcp.js?v=<?= @filemtime(__DIR__ . '/assets/mcp.js') ?>"></script>
  <script src="assets/movil.js?v=<?= @filemtime(__DIR__ . '/assets/movil.js') ?>"></script>
  <script src="assets/notas-sistema.js?v=<?= @filemtime(__DIR__ . '/assets/notas-sistema.js') ?>"></script>
  <script src="assets/diseno.js?v=<?= @filemtime(__DIR__ . '/assets/diseno.js') ?>"></script>
  <script src="assets/admin.js?v=<?= @filemtime(__DIR__ . '/assets/admin.js') ?>"></script>
<?php endif; ?>
</body>
</html>
