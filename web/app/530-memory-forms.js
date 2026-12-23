// The forms of the memory page: skill, script, notes.

$('#skill-save').onclick = async () => {
  try { await post('api/skills/' + encodeURIComponent(state.skill), { content: $('#skill-editor').value }); $('#skill-state').textContent = 'Saved'; loadSkills(); }
  catch (e) { toast(e.message); }
};
$('#skill-cancel').onclick = () => { $('#skill-edit').hidden = true; };
$('#script-save').onclick = async () => {
  try {
    if (state.script) await post('api/scripts/' + encodeURIComponent(state.script), { content: $('#script-editor').value });
    else state.script = (await post('api/scripts', { content: $('#script-editor').value })).name; // a new one: named by its header
    $('#script-state').textContent = 'Saved'; loadScripts();
  } catch (e) { toast(e.message); }
};
$('#script-new').onclick = () => {
  state.script = null; $('#script-state').textContent = ''; $('#script-edit').hidden = false;
  $('#script-editor').value = `"""\nname: my-script\ndescription: ${t('What it does, so the assistant knows when to use it')}\nusage: my-script <in.csv> <out.csv>\n"""\nimport sys\n\n`;
  $('#script-editor').focus();
};
$('#script-upload').onchange = async e => {
  const f = e.target.files[0]; e.target.value = '';
  if (!f) return;
  try {
    const { name } = await post('api/scripts', { content: await f.text(), name: f.name.replace(/\.py$/i, '') });
    toast(t('Script {name} added', { name })); loadScripts();
  } catch (err) { toast(err.message); }
};
$('#script-cancel').onclick = () => { $('#script-edit').hidden = true; };
function memChanged() {
  const dirty = memField.value !== (state.memFiles[state.memFile] ?? '');
  $('#mem-state').textContent = dirty ? 'Unsaved changes' : ''; $('#mem-revert').hidden = !dirty;
  if (state.memInfo.dirty !== dirty) { state.memInfo.dirty = dirty; renderMemNav(); }
}
$('#mem-revert').onclick = () => loadMemoryTab();
$('#mem-save').onclick = async () => {
  try {
    const file = state.memFile, content = memField.value;
    await post('api/memory', { file, content });
    state.memFiles[file] = content; $('#mem-state').textContent = 'Saved';
    $('#mem-revert').hidden = true; state.memInfo.dirty = false; renderMemNav();
  } catch (e) { toast(e.message); }
};
