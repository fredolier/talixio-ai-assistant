// Signing in to the admin page, and its first setup.
async function showGate() {
  $('#app').hidden = true; $('#gate').hidden = false;
  const me = await api('api/me');
  if (me.signed_in) return start();
  $('#login').hidden = !me.configured; $('#setup').hidden = me.configured;
  (me.configured ? $('#l-pw') : $('#s-code')).focus();
}
$('#login').onsubmit = async e => {
  e.preventDefault(); $('#l-err').textContent = '';
  try { await api('api/login', { password: $('#l-pw').value, code: $('#l-code').value }); $('#l-pw').value = $('#l-code').value = ''; await start(); }
  catch (err) { $('#l-err').textContent = err.message; }
};
$('#setup').onsubmit = async e => {
  e.preventDefault(); $('#s-err').textContent = '';
  try {
    if ($('#s-step2').hidden) {
      const d = await api('api/setup', { setup_code: $('#s-code').value });
      $('#s-secret').textContent = d.secret.replace(/(.{4})/g, '$1 ').trim();
      const qr = qrcode(0, 'M'); qr.addData(d.uri); qr.make(); $('#s-qr').innerHTML = qr.createSvgTag({ cellSize: 4, margin: 4, scalable: true });
      $('#s-step2').hidden = false; $('#s-btn').textContent = t('Finish'); $('#s-pw').focus();
    } else {
      await api('api/setup', { setup_code: $('#s-code').value, password: $('#s-pw').value, code: $('#s-totp').value });
      await start();
    }
  } catch (err) { $('#s-err').textContent = err.message; }
};
