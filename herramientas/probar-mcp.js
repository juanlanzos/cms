/**
 * Prueba "Conectar una IA" (cms/mcp.php) contra una COPIA de un sitio, nunca contra el sitio en vivo: crea, cambia y
 * borra cosas. En la copia, config.local.php tiene que llevar 'indexnow_clave' => '', y 'sitio_url' y 'capa_base' => la dirección local.
 *   node herramientas/probar-mcp.js http://127.0.0.1:8099 usuario clave
 */
const crypto = require('crypto');
const [B, USUARIO, CLAVE] = process.argv.slice(2);
if (!/^http:\/\/(127\.0\.0\.1|localhost)/.test(B || '')) { console.error('Solo contra una copia local'); process.exit(2); }
const U = B + '/cms/mcp.php';
let bien = 0, mal = 0;
const ver = (que, ok, x) => { ok ? bien++ : mal++; if (!ok) console.log('✗', que, x === undefined ? '' : JSON.stringify(x).slice(0, 600)); };
const J = { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream' };
let id = 0;
const pedir = async (llave, method, params, cab = {}) => {
  const r = await fetch(U, { method: 'POST', headers: { ...J, ...(llave ? { Authorization: 'Bearer ' + llave } : {}), ...cab }, body: JSON.stringify({ jsonrpc: '2.0', id: ++id, method, params }) });
  const t = await r.text();
  let j = null; try { j = JSON.parse(t); } catch (e) { if (t) console.log('  no es JSON:', method, t.slice(0, 400)); }
  return { s: r.status, j, h: r.headers };
};
const usar = (llave) => async (name, args = {}) => {
  const { j } = await pedir(llave, 'tools/call', { name, arguments: args });
  const t = j?.result?.content?.[0]?.text;
  let d = t; try { d = JSON.parse(t); } catch (e) { /* texto */ }
  return { mal: j?.error ? j.error.message : j?.result?.isError, d };
};
const form = (o) => ({ method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams(o), redirect: 'manual' });

(async () => {
  /* entrar al panel como persona */
  let gal = '';
  const toma = (r) => { const c = r.headers.getSetCookie().map((x) => x.split(';')[0]); if (c.length) gal = c.join('; '); };
  let r = await fetch(B + '/cms/'); toma(r);
  let csrf = (await r.text()).match(/name="csrf" value="([^"]+)"/)[1];
  r = await fetch(B + '/cms/', { ...form({ csrf, action: 'login', username: USUARIO, password: CLAVE }), headers: { 'Content-Type': 'application/x-www-form-urlencoded', Cookie: gal } }); toma(r);
  csrf = (await (await fetch(B + '/cms/', { headers: { Cookie: gal } })).text()).match(/data-csrf="([^"]+)"/)[1];
  const panel = async (action, d = {}) => (await fetch(B + '/cms/api.php', { method: 'POST', headers: { 'Content-Type': 'application/json', Cookie: gal }, body: JSON.stringify({ action, csrf, ...d }) })).json();

  ver('sin CSRF no', (await panel('mcp_estado', { csrf: 'x' })).ok === false);
  await panel('modulo_cambiar', { id: 'mcp', instalar: true });
  const nuevo = async (nombre, nivel, mensajes = false) => (await panel('mcp_crear', { nombre, nivel, mensajes })).data.nuevo;
  const TODO = await nuevo('Prueba todo', 'todo'), CAMBIAR = await nuevo('Prueba cambiar', 'cambiar'), MIRAR = await nuevo('Prueba mirar', 'mirar', true);
  ver('código', /^habi_[0-9a-f]{40}$/.test(TODO.codigo));
  ver('el código no se vuelve a mostrar', !JSON.stringify(await panel('mcp_estado')).includes(TODO.codigo));
  ver('nivel inventado no', (await panel('mcp_crear', { nombre: 'x', nivel: 'dios' })).ok === false);

  /* sin código */
  r = await pedir('', 'tools/list');
  ver('sin código 401', r.s === 401 && /resource_metadata="[^"]+paso=recurso"/.test(r.h.get('www-authenticate')), r);
  r = await pedir('habi_' + '0'.repeat(40), 'tools/list');
  ver('código malo 401', r.s === 401 && /invalid_token/.test(r.h.get('www-authenticate')));
  ver('código en la dirección no', (await fetch(U + '?token=' + TODO.codigo, { method: 'POST', headers: J, body: '{}' })).status === 401);
  ver('otra web no', (await pedir(TODO.codigo, 'tools/list', {}, { Origin: 'https://malo.com' })).s === 403);
  ver('GET 405', (await fetch(U, { headers: { Authorization: 'Bearer ' + TODO.codigo } })).status === 405);

  /* conexión como Claude: datos, registro, página, llave, renovación */
  for (const p of ['/.well-known/oauth-protected-resource/cms/mcp.php', '/.well-known/oauth-protected-resource', '/cms/mcp.php?paso=recurso']) {
    const x = await fetch(B + p); ver('recurso ' + p, x.status === 200 && (await x.json()).resource === U, x.status);
  }
  for (const p of ['/.well-known/oauth-authorization-server/cms/mcp.php', '/.well-known/openid-configuration/cms/mcp.php', '/cms/mcp.php/.well-known/openid-configuration']) {
    const x = await fetch(B + p); ver('servidor ' + p, x.status === 200 && (await x.json()).issuer === U, x.status);
  }
  const VUELTA = 'https://claude.ai/api/mcp/auth_callback';
  const reg = (u) => fetch(U + '?paso=registro', { method: 'POST', headers: J, body: JSON.stringify({ client_name: 'x', redirect_uris: u }) });
  ver('registro de otra web no', (await reg(['https://malo.com/cb'])).status === 400);
  ver('registro truchado no', (await reg(['https://claude.ai.malo.com/api/mcp/auth_callback', 'https://chatgpt.com/connector/oauth/../../x'])).status === 400);
  const cli = (await (await reg([VUELTA])).json()).client_id;
  const conectar = async (client_id, vuelta, codigo, cambio = {}) => {
    const v = crypto.randomBytes(32).toString('base64url');
    const q = { response_type: 'code', client_id, redirect_uri: vuelta, code_challenge: crypto.createHash('sha256').update(v).digest('base64url'), code_challenge_method: 'S256', state: 'est&1', resource: U, ...cambio };
    const g = await fetch(U + '?paso=entrar&' + new URLSearchParams(q), { redirect: 'manual' });
    const p = g.status === 200 ? await fetch(U + '?paso=entrar', form({ ...q, codigo })) : g;
    return { v, g, p, a: p.headers.get('location') ? new URL(p.headers.get('location')) : null };
  };
  let c = await conectar(cli, VUELTA, TODO.codigo);
  ver('vuelve a la IA', c.p.status === 302 && c.a.href.startsWith(VUELTA) && c.a.searchParams.get('state') === 'est&1' && c.a.searchParams.get('iss') === U, c.p.status);
  const llave = (o) => fetch(U + '?paso=llave', form({ client_id: cli, resource: U, ...o }));
  const canje = { grant_type: 'authorization_code', code: c.a.searchParams.get('code'), redirect_uri: VUELTA, code_verifier: c.v };
  let t = await (await llave(canje)).json();
  ver('llave', t.access_token && t.refresh_token && t.expires_in === 3600, t);
  ver('el pase sirve una vez', (await (await llave(canje)).json()).error === 'invalid_grant');
  ver('la llave anda', (await pedir(t.access_token, 'tools/list')).j.result.tools.length > 20);
  ver('la renovación no es llave', (await pedir(t.refresh_token, 'tools/list')).s === 401);
  const t2 = await (await llave({ grant_type: 'refresh_token', refresh_token: t.refresh_token })).json();
  ver('renueva', t2.access_token && t2.access_token !== t.access_token, t2);
  ver('renovar con otro cliente no', (await (await llave({ grant_type: 'refresh_token', refresh_token: t2.refresh_token, client_id: 'x' })).json()).error === 'invalid_grant');
  c = await conectar(cli, VUELTA, TODO.codigo);
  ver('verificador malo no', (await (await llave({ ...canje, code: c.a.searchParams.get('code'), code_verifier: 'x'.repeat(43) })).json()).error === 'invalid_grant');
  c = await conectar(cli, 'https://malo.com/cb', TODO.codigo); ver('vuelta ajena: no redirige', c.g.status === 400 && !c.a);
  c = await conectar(cli, 'https://chatgpt.com/connector/oauth/abc', TODO.codigo); ver('cliente de otra vuelta no', c.g.status === 400);
  c = await conectar('https://claude.ai/oauth/x.json', VUELTA, TODO.codigo); ver('cliente por dirección (CIMD)', c.p.status === 302 && c.a.searchParams.get('code'));
  c = await conectar(cli, VUELTA, TODO.codigo, { code_challenge_method: 'plain' }); ver('sin S256 no', c.a?.searchParams.get('error') === 'invalid_request');
  c = await conectar(cli, VUELTA, TODO.codigo, { resource: 'https://otro.com/mcp' }); ver('otro sitio no', c.a?.searchParams.get('error') === 'invalid_target');
  const loc = (await (await reg(['http://localhost:1234/callback'])).json()).client_id;
  c = await conectar(loc, 'http://localhost:9999/callback', CAMBIAR.codigo); ver('programa local, otro puerto', c.p.status === 302);
  const cg = 'https://chatgpt.com/connector/oauth/AbC123';
  c = await conectar((await (await reg([cg])).json()).client_id, cg, CAMBIAR.codigo); ver('ChatGPT', c.p.status === 302);
  c = await conectar(cli, VUELTA, 'habi_malo'); ver('código malo en la página', c.p.status === 403 && !c.a);

  /* protocolo */
  r = await pedir(TODO.codigo, 'initialize', { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'x', version: '1' } });
  ver('saludo', r.j.result.protocolVersion === '2025-06-18' && r.j.result.capabilities.tools && r.j.result.instructions, r.j);
  ver('saludo versión rara', (await pedir(TODO.codigo, 'initialize', { protocolVersion: '1999-01-01' })).j.result.protocolVersion === '2025-11-25');
  ver('aviso 202', (await fetch(U, { method: 'POST', headers: { ...J, Authorization: 'Bearer ' + TODO.codigo }, body: '{"jsonrpc":"2.0","method":"notifications/initialized"}' })).status === 202);
  ver('ping', JSON.stringify((await pedir(TODO.codigo, 'ping')).j.result) === '{}');
  ver('método raro', (await pedir(TODO.codigo, 'recursos/x')).j.error.code === -32601);
  const N = '2026-07-28', meta = { _meta: { 'io.modelcontextprotocol/protocolVersion': N } };
  const moderno = (m, p = {}, cab = {}) => pedir(TODO.codigo, m, { ...p, ...meta }, { 'MCP-Protocol-Version': N, 'Mcp-Method': m, ...cab });
  r = await moderno('server/discover'); ver('nuevo: descubrir', r.j.result?.resultType === 'complete' && r.j.result.supportedVersions.includes(N) && r.j.result.ttlMs, r.j);
  r = await moderno('tools/list'); ver('nuevo: lista', r.j.result?.cacheScope === 'private' && r.j.result.tools.length > 20);
  r = await moderno('tools/call', { name: 'sitio_ver', arguments: {} }, { 'Mcp-Name': 'sitio_ver' }); ver('nuevo: usar', r.j.result?.isError === false, r.j);
  r = await moderno('tools/call', { name: 'sitio_ver', arguments: {} }, { 'Mcp-Name': 'otra' }); ver('nuevo: encabezado distinto', r.s === 400 && r.j.error.code === -32020);
  r = await moderno('no/existe'); ver('nuevo: método raro 404', r.s === 404);
  r = await pedir(TODO.codigo, 'tools/list', {}, { 'MCP-Protocol-Version': '2030-01-01' }); ver('versión no conocida', r.s === 400 && r.j.error.code === -32022);

  /* permisos */
  const T = usar(TODO.codigo), C = usar(CAMBIAR.codigo), M = usar(MIRAR.codigo);
  if ((await T('paginas_listar')).mal) console.log('buscar páginas:', JSON.stringify((await T('paginas_buscar')).d).slice(0, 300));
  const lista = async (l) => (await pedir(l, 'tools/list')).j.result.tools;
  const lt = await lista(TODO.codigo), lc = await lista(CAMBIAR.codigo), lm = await lista(MIRAR.codigo);
  console.log('herramientas:', lt.length, lc.length, lm.length);
  ver('mirar: todas de solo lectura', lm.every((x) => x.annotations.readOnlyHint));
  ver('cambiar: ninguna de borrar', lc.every((x) => !x.annotations.destructiveHint));
  ver('nombres y esquemas', lt.every((x) => /^[a-z_]{1,64}$/.test(x.name) && x.inputSchema.type === 'object' && !Array.isArray(x.inputSchema.properties)));
  ver('mirar no edita', (await M('pagina_editar', { pagina: 'index.php', cambios: [{ parte: '0', valores: { texto: 'x' } }] })).mal);
  ver('cambiar no borra', (await C('nota_borrar', { nota: 'x', confirmar: true })).mal);
  ver('usuarios no existe', (await T('users')).mal && (await T('add_user', { username: 'x' })).mal);
  ver('no se instala a sí mismo', (await T('modulo_cambiar', { modulo: 'mcp', instalar: false, confirmar: true })).mal);
  ver('argumento desconocido', (await T('sitio_ver', { x: 1 })).mal);

  /* páginas */
  const pags = (await T('paginas_listar')).d; ver('páginas', pags.length > 0, pags);
  const P = pags.find((x) => /honorarios/.test(x.id)) || pags[0];
  const antes = await (await fetch(B + new URL(P.url).pathname)).text();
  let v = (await T('pagina_ver', { pagina: P.id })).d;
  ver('ver página', v.partes?.length > 5 && v.partes.some((x) => x.texto), v);
  const parte = v.partes.find((x) => x.tipo === 'texto' && x.texto?.length > 15 && !x.con_formato && !x.parte.startsWith('g-'));
  r = await C('pagina_editar', { pagina: P.id, cambios: [{ parte: parte.parte, valores: { texto: 'Texto de prueba <b>puesto</b> por la IA' } }] });
  ver('editar página', !r.mal && r.d.publicado, r);
  const con = await (await fetch(B + new URL(P.url).pathname)).text();
  ver('se ve en el sitio, sin HTML colado', con.includes('Texto de prueba &lt;b&gt;puesto&lt;/b&gt; por la IA'), con.match(/Texto de prueba.{60}/)?.[0]);
  v = (await T('pagina_ver', { pagina: P.id, buscar: 'puesto' })).d; ver('buscar en la página', v.partes.length === 1 && v.partes[0].cambiada, v.partes);
  const otra = (await T('pagina_ver', { pagina: P.id })).d.partes.find((x) => x.tipo === 'texto' && x.parte !== parte.parte && x.texto?.length > 10 && !x.con_formato);
  await C('pagina_editar', { pagina: P.id, cambios: [{ parte: otra.parte, valores: { color: '#aa0000' } }] });
  ver('un cambio no pisa el anterior', (await (await fetch(B + new URL(P.url).pathname)).text()).includes('Texto de prueba'));
  ver('parte que no existe', (await T('pagina_editar', { pagina: P.id, cambios: [{ parte: '99.99', valores: { texto: 'x' } }] })).mal);
  ver('dato que no acepta', (await T('pagina_editar', { pagina: P.id, cambios: [{ parte: parte.parte, valores: { onclick: 'x' } }] })).mal);
  ver('página que no existe', (await T('pagina_ver', { pagina: '../../config.php' })).mal);
  await T('pagina_editar', { pagina: P.id, cambios: [{ parte: parte.parte, valores: { texto: null } }, { parte: otra.parte, valores: { color: null } }] });
  const vuelta = await (await fetch(B + new URL(P.url).pathname)).text();
  ver('null vuelve a como era', vuelta.includes(parte.texto.slice(0, 15)) && !vuelta.includes('Texto de prueba'));
  ver('la página quedó igual que antes', vuelta.trim() === antes.trim(), { antes: antes.length, ahora: vuelta.length });
  v = (await T('pagina_ver', { pagina: P.id, bloques: true })).d; ver('bloques', v.partes.some((x) => x.tipo === 'bloque'));
  for (const n of ['bloques_ver', 'comunes_ver', 'metadatos_ver', 'fotos_listar', 'variables_ver', 'estadisticas_ver', 'robots_ver', 'robots_archivos_ver', 'bitacora_ver', 'modulos_ver', 'notas_listar', 'formulario_ver']) {
    if (!lt.some((x) => x.name === n)) { console.log('  (sin', n + ')'); continue; }
    r = await T(n); ver(n, !r.mal, r); if (JSON.stringify(r.d ?? '').length > 60000) console.log('  largo:', n, JSON.stringify(r.d).length);
  }

  /* crear, armar y borrar una página (solo sitios en HTML) */
  r = await C('pagina_crear', { copiar_de: (pags.find((x) => !/index\.html$/.test(x.id)) || P).id, titulo: 'Página de prueba' });
  if (/PHP/.test(r.d)) console.log('  (sitio en PHP: no se crean páginas)');
  else {
    ver('crear página', !r.mal && r.d.pagina, r);
    const np = r.d.pagina;
    ver('queda en borrador', (await T('paginas_listar')).d.find((x) => x.id === np)?.borrador === true);
    const w = (await T('bloques_ver')).d; const wid = w.widgets?.[0]?.id ?? Object.keys(w.widgets || {})[0];
    r = await C('bloque_agregar', { pagina: P.id, bloque: String(wid) }); ver('agregar bloque', !r.mal && r.d.parte_nueva, [r, wid]);
    r = await C('pagina_estado', { pagina: np, estado: 'publicada' }); ver('publicar página', !r.mal, r);
    ver('página en el sitio', (await fetch(B + '/' + np)).status === 200);
    ver('pasar a borrador pide confirmar', (await T('pagina_estado', { pagina: np, estado: 'borrador' })).d.requiere_confirmacion);
    ver('borrar página pide confirmar', (await T('pagina_borrar', { pagina: np })).d.requiere_confirmacion);
    ver('borrar página', (await T('pagina_borrar', { pagina: np, confirmar: true })).d.borrada === np && (await fetch(B + '/' + np)).status === 404);
  }

  /* metadatos */
  r = await C('metadatos_guardar', { pagina: P.id, description: 'Descripción de prueba' }); ver('metadatos', !r.mal && r.d.queda.description === 'Descripción de prueba', r);
  r = await C('metadatos_guardar', { pagina: P.id, og_title: 'Compartido' }); ver('metadatos: no pisa lo otro', r.d.queda.description === 'Descripción de prueba' && r.d.queda.og_title === 'Compartido', r);
  await C('metadatos_guardar', { pagina: P.id, description: '', og_title: '' });
  ver('metadatos generales piden confirmar', (await T('metadatos_generales_guardar', { site_name: 'X' })).d.requiere_confirmacion);
  ver('metadatos generales: cambiar no alcanza', (await C('metadatos_generales_guardar', { site_name: 'X', confirmar: true })).mal);

  /* notas */
  r = await C('nota_guardar', { titulo: 'Nota de prueba', contenido: '<p>Hola <strong>mundo</strong></p><script>alert(1)</script>', etiquetas: ['uno', 'dos'], resumen: 'Resumen' });
  ver('nota nueva en borrador', !r.mal && r.d.estado === 'borrador', r);
  const nota = r.d.nota;
  r = await C('nota_guardar', { nota, reemplazos: [{ buscar: 'Hola', poner: 'Chau' }] }); ver('reemplazo', !r.mal, r);
  let n = (await T('nota_ver', { nota })).d; ver('nota: cambió solo eso', n.content.includes('Chau <strong>') && n.tags.length === 2 && n.excerpt === 'Resumen' && !n.content.includes('<script'), n);
  ver('reemplazo dudoso no', (await C('nota_guardar', { nota, reemplazos: [{ buscar: 'o', poner: 'x' }] })).mal);
  ver('no pisa cambios de otro', (await C('nota_guardar', { nota, titulo: 'x', modificada: '2020-01-01' })).mal);
  r = await C('nota_guardar', { nota, estado: 'publicada' }); ver('publicar', r.d.estado === 'publicada', r);
  ver('cambiar un texto no la despublica', (await C('nota_guardar', { nota, resumen: 'Otro' })).d.estado === 'publicada');
  ver('cambiar no puede despublicar', (await C('nota_guardar', { nota, estado: 'borrador', confirmar: true })).mal);
  ver('cambiar la dirección pide confirmar', (await T('nota_guardar', { nota, direccion: 'otra-direccion' })).d.requiere_confirmacion);
  ver('versiones', (await T('nota_versiones', { nota })).d.length > 0);
  ver('listar', (await T('notas_listar', { buscar: 'prueba' })).d.some((x) => x.nota === nota));
  ver('borrar pide confirmar', (await T('nota_borrar', { nota })).d.requiere_confirmacion && (await T('nota_ver', { nota })).d.slug === nota);
  ver('borrar', (await T('nota_borrar', { nota, confirmar: true })).d.borrada === nota && (await T('nota_ver', { nota })).mal);

  /* fotos: nada de la red interna */
  for (const e of ['http://example.com/a.jpg', 'https://127.0.0.1/a.jpg', 'https://localhost/a.jpg', 'https://169.254.169.254/latest', 'https://[::1]/a', 'https://10.0.0.1/a.jpg', 'https://[::ffff:127.0.0.1]/a', 'file:///etc/passwd', 'https://a@127.0.0.1/x', 'https://2130706433/x', 'https://0x7f.1/x']) ver('foto de ' + e, (await C('foto_subir', { enlace: e })).mal);

  /* variables y bitácora */
  r = await C('variables_guardar', { variables: [{ nombre: 'prueba_ia', valor: '10' }] }); ver('variable', !r.mal && r.d.variables.some((x) => x.nombre === 'prueba_ia'), r);
  r = await C('variables_guardar', { variables: [{ nombre: 'otra_ia', valor: '20' }] }); ver('variable: suma', r.d.variables.length >= 2, r);
  ver('quitar variable pide confirmar', (await T('variables_guardar', { variables: [{ nombre: 'otra_ia', quitar: true }] })).d.requiere_confirmacion);
  await T('variables_guardar', { variables: [{ nombre: 'otra_ia', quitar: true }, { nombre: 'prueba_ia', quitar: true }], confirmar: true });
  r = await C('bitacora_anotar', { titulo: 'Prueba IA', pagina: '/honorarios' }); ver('bitácora', !r.mal, r);
  ver('bitácora se ve', (await T('bitacora_ver')).d.some((x) => x.titulo === 'Prueba IA'));

  /* datos sensibles */
  r = await T('formulario_ver'); ver('formulario sin claves ni mensajes', !/smtp|pass/i.test(JSON.stringify(r.d)) && typeof r.d.ultimos_mensajes === 'string', r);
  ver('mensajes con permiso', Array.isArray((await M('formulario_ver')).d.ultimos_mensajes));

  /* cortar el acceso */
  await panel('mcp_editar', { id: TODO.id, activa: false }); ver('pausa corta código y llave', (await pedir(TODO.codigo, 'ping')).s === 401 && (await pedir(t2.access_token, 'ping')).s === 401);
  await panel('mcp_editar', { id: TODO.id, activa: true }); ver('al activar vuelve', (await pedir(t2.access_token, 'ping')).s === 200);
  const cam = (await panel('mcp_codigo', { id: TODO.id })).data.nuevo.codigo;
  ver('código nuevo corta lo viejo', (await pedir(TODO.codigo, 'ping')).s === 401 && (await pedir(t2.access_token, 'ping')).s === 401 && (await pedir(cam, 'ping')).s === 200);
  const e = (await panel('mcp_estado')).data; ver('registro', e.registro.length > 10 && e.registro.some((x) => x.que === 'nota_borrar') && !JSON.stringify(e).includes('habi_'), e.registro);
  for (const x of [TODO, CAMBIAR, MIRAR]) await panel('mcp_quitar', { id: x.id });
  ver('quitar', (await pedir(cam, 'ping')).s === 401 && (await panel('mcp_estado')).data.conexiones.length === 0);
  for (let i = 0; i < 6; i++) c = await conectar(cli, VUELTA, 'habi_' + String(i).repeat(40));
  ver('tope de intentos', /Demasiados intentos/.test(await c.p.text()));
  ver('los datos no se ven por web', (await fetch(B + '/cms/data/mcp.json')).status === 403);
  console.log(`${bien} bien, ${mal} mal`); process.exit(mal ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
