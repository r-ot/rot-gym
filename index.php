<?php
declare(strict_types=1);

// Im Produktivbetrieb Fehler nur protokollieren, nicht im Browser anzeigen.
// error_reporting(E_ALL);
// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');

// SPLIT Gym Log – PHP 7.4+, keine Datenbank erforderlich.
$dataFile = __DIR__ . '/data/trainings.json';
if (!is_readable($dataFile)) {
    http_response_code(500);
    exit('Trainingsdatei fehlt: data/trainings.json');
}

try {
    $data = json_decode((string) file_get_contents($dataFile), true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    http_response_code(500);
    exit('Ungültiges Trainings-JSON. Bitte Datei prüfen.');
}

$sessions = $data['sessions'] ?? [];
$exercises = $data['exercises'] ?? [];
$stats = $data['stats'] ?? [];
$monthCounts = $stats['sessions_by_month'] ?? [];
$period = $data['period'] ?? [];

if (!is_array($sessions) || !is_array($exercises)) {
    http_response_code(500);
    exit('Unerwartetes Trainings-JSON-Schema.');
}

$workSetCount = 0;
foreach ($sessions as $session) {
    foreach (($session['exercises'] ?? []) as $exercise) {
        foreach (($exercise['sets'] ?? []) as $set) {
            if (($set['set_type'] ?? '') === 'working') {
                $workSetCount++;
            }
        }
    }
}

function safeJson($value): string
{
    return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
}

function esc($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <title>SPLIT — Gym Log</title>
    <link rel="stylesheet" href="assets/css/rot.css?v=1">
   
</head>
<body>
<div class="container">
    <header class="topbar">
		<?php //echo PHP_VERSION;?>
        <div class="brand"><div class="logo">r.ot</div><div><div class="eyebrow">Training Analytics</div><h1>SPLIT Gym Log</h1></div></div>
        <div class="period"><?= esc($period['from'] ?? '–') ?> bis <?= esc($period['to'] ?? '–') ?><br>Import v<?= esc($data['schema_version'] ?? '?') ?></div>
    </header>
    <section class="intro"><h2>Dein Trainingsverlauf.</h2><p>Übung auswählen, Progression ansehen und jede Einheit im Detail öffnen.</p></section>
   <a href="./new.php" class="rot-btn rot-btn--primary gym-new-workout">
        <span>+</span> New Workout
    </a>
    <section class="stats">
        <div class="metric"><div class="value"><?= count($sessions) ?></div><div class="label">Trainingseinheiten</div></div>
        <div class="metric"><div class="value"><?= (int) ($stats['exercise_entries'] ?? 0) ?></div><div class="label">Übungseinträge</div></div>
        <div class="metric"><div class="value"><?= $workSetCount ?></div><div class="label">Arbeitssätze*</div></div>
        <div class="metric"><div class="value"><?= count($exercises) ?></div><div class="label">Übungstypen</div></div>
    </section>
    <section class="panel" id="trainingHistory">
        <div class="section-top">
            <div><h3>Trainingstagebuch</h3><div class="sub">Alle Einheiten chronologisch, mit allen Übungen und Sätzen.</div></div>
            <div id="resultsCount" class="sub" aria-live="polite">Alle Einheiten</div>
        </div>
        <div class="filter-grid">
            <div class="control"><label for="typeFilter">Trainingstyp</label><select id="typeFilter">
                <option value="">Alle Typen</option><option value="hard_a">Hard A</option><option value="hard_b">Hard B</option>
                <option value="mod_a">Mod A</option><option value="mod_b">Mod B</option><option value="lower">Legs / Lower</option>
            </select></div>
            <div class="control"><label for="dayFilter">Split</label><select id="dayFilter">
                <option value="">Alle Splits</option><option value="A">Alle A-Tage</option><option value="B">Alle B-Tage</option><option value="Lower">Lower</option>
            </select></div>
            <div class="control"><label for="muscleFilter">Muskelgruppe</label><select id="muscleFilter"><option value="">Alle Muskelgruppen</option></select></div>
            <div class="control"><label for="historyExerciseFilter">Übung</label><select id="historyExerciseFilter"><option value="">Alle Übungen</option></select></div>
            <div class="control"><label for="orderFilter">Reihenfolge</label><select id="orderFilter">
                <option value="desc">Neueste zuerst</option><option value="asc">Älteste zuerst</option>
            </select></div>
        </div>
        <div class="filter-toolbar">
            <span id="filterCaption" class="filter-caption">Ungefilterte Übersicht</span>
            <button type="button" id="resetFilters" class="btn-quiet">Filter zurücksetzen</button>
        </div>
        <div id="sessionList" class="sessions"></div>
        <button type="button" id="loadMore" class="btn hide">Weitere Einheiten laden</button>
    </section>
    <section class="panel" id="exerciseProgress">
        <div class="panel-header">
            <div><h3>Übungs-Progression</h3><div class="sub">Höchstes dokumentiertes Arbeitsgewicht pro Einheit; Warm-ups ausgeschlossen.</div></div>
            <div class="control" style="min-width:230px"><label for="exerciseSelect">Übung</label><select id="exerciseSelect"></select>
                <button type="button" id="showExerciseInJournal" class="btn-quiet jump-chart">Im Tagebuch filtern</button>
            </div>
        </div>
        <div class="chart-layout">
            <div class="chartbox"><canvas id="progressChart" role="img" aria-label="Gewichtsverlauf der ausgewählten Übung"></canvas><div id="chartError" class="empty hide">Das Diagramm ist nicht verfügbar. Die Trainingslogs darunter funktionieren weiterhin.</div></div>
            <aside class="chart-aside">
                <div><div class="aside-label">Bestes Arbeitsgewicht</div><div id="topWeight" class="aside-number accent">–</div><div class="tiny">kg wie im Log angegeben</div></div>
                <div><div class="aside-label">Trainingseinheiten</div><div id="exerciseSessions" class="aside-number">–</div><div class="tiny">mit dieser Übung</div></div>
                <div><div class="aside-label">Zuletzt erfasst</div><div id="lastTrained" class="aside-number" style="font-size:16px">–</div></div>
                <div class="tiny warning">Maschinenwerte und Gewichte pro Kurzhantel werden nicht miteinander verglichen.</div>
            </aside>
        </div>
        <div class="exercise-history">
            <h4>Wann und wie trainiert?</h4>
            <div id="exerciseHistoryCaption" class="sub">Arbeitssätze je Trainingstag</div>
            <div class="exercise-history-scroll">
                <table class="exercise-history-table"><thead><tr><th>Datum</th><th>Training</th><th>Arbeitssätze (kg × Wdh.)</th></tr></thead>
                <tbody id="exerciseHistoryRows"></tbody></table>
            </div>
        </div>
    </section>
    <section class="panel">
        <h3>Trainingsfrequenz</h3><div class="sub">Einheiten pro Monat laut Import</div>
        <div class="month-bars">
            <?php $maxMonth = max(1, ...(array_values($monthCounts) ?: [1])); ?>
            <?php foreach ($monthCounts as $month => $count): ?>
            <div class="month"><strong><?= (int) $count ?></strong><div class="bar" style="height:<?= round(80 * (int) $count / $maxMonth, 1) ?>px"></div><small><?= esc(substr((string) $month, 5)) ?>/<?= esc(substr((string) $month, 2, 2)) ?></small></div>
            <?php endforeach; ?>
        </div>
    </section>
    <div class="footer">* Nur als „working“ klassifizierte Sätze. Daten werden unverändert aus dem Trainings-JSON gelesen; unvollständige Werte bleiben leer. Kein Cloud-Upload.</div>
</div>
<script>
'use strict';
const sessions = <?= safeJson($sessions) ?>;
const exercises = <?= safeJson($exercises) ?>;
const byId = Object.fromEntries(exercises.map(e => [e.id, e]));
const number = x => typeof x === 'number' && Number.isFinite(x) ? x : null;
const showNumber = x => number(x) === null ? '–' : String(x).replace('.', ',');
const escapeHtml = x => String(x ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const dateFmt = s => {if (!/^\d{4}-\d{2}-\d{2}$/.test(s||'')) return s || '–'; const [y,m,d]=s.split('-');return `${d}.${m}.${y}`};
const intensityName = {hard:'Hard', moderate:'Mod', easy:'Easy',lower:'Lower'};
const muscleNames = {
    back:'Rücken',chest:'Brust',biceps:'Bizeps',triceps:'Trizeps',shoulders:'Schultern',
    side_delts:'Seitliche Schulter',rear_delts:'Hintere Schulter',legs:'Beine',glutes:'Gesäß',
    calves:'Waden',core:'Bauch / Core',lower_back:'Unterer Rücken',traps:'Trapez',chest_triceps:'Brust / Trizeps'
};
const exerciseSelect = document.querySelector('#exerciseSelect');
const used = new Set(sessions.flatMap(s => (s.exercises||[]).map(e=>e.exercise_id)));
const sortedEx = exercises.filter(e=>used.has(e.id)).sort((a,b)=>a.name.localeCompare(b.name,'de'));
for (const ex of sortedEx) {
    const opt=document.createElement('option'); opt.value=ex.id; opt.textContent=ex.name; exerciseSelect.appendChild(opt);
}
exerciseSelect.value = used.has('chest_flat_db') ? 'chest_flat_db' : (sortedEx[0]?.id || '');
let chart = null;

function bestFor(session, exerciseId) {
    const ex = (session.exercises||[]).find(e=>e.exercise_id===exerciseId);
    if (!ex) return null;
    const work = (ex.sets||[]).filter(s=>s.set_type==='working');
    const main = work.filter(s=>number(s.weight_kg)!==null).sort((a,b)=>b.weight_kg-a.weight_kg || (b.reps??0)-(a.reps??0))[0];
    const left = work.filter(s=>number(s.weight_left_kg)!==null).sort((a,b)=>b.weight_left_kg-a.weight_left_kg)[0];
    const right = work.filter(s=>number(s.weight_right_kg)!==null).sort((a,b)=>b.weight_right_kg-a.weight_right_kg)[0];
    return {weight: main?.weight_kg ?? null, left: left?.weight_left_kg ?? null, right: right?.weight_right_kg ?? null, reps: main?.reps ?? null, sets: work.length};
}
function setToken(s) {
    let weight = number(s.weight_kg) !== null ? showNumber(s.weight_kg) + ' kg' :
        (number(s.weight_left_kg) !== null || number(s.weight_right_kg) !== null ? `L ${showNumber(s.weight_left_kg)} / R ${showNumber(s.weight_right_kg)} kg` : '– kg');
    let reps = s.reps_left != null || s.reps_right != null ? `L ${showNumber(s.reps_left)} / R ${showNumber(s.reps_right)}` : showNumber(s.reps);
    if (s.duration_seconds != null && s.reps == null) reps = `${showNumber(s.duration_seconds)} s`;
    return `${weight} × ${reps}`;
}
function renderExerciseHistory(rows, id) {
    const body = document.querySelector('#exerciseHistoryRows');
    const rec = [...rows].reverse();
    document.querySelector('#exerciseHistoryCaption').textContent = `${rec.length} Einheiten · neueste zuerst · Warm-ups ausgenommen`;
    body.innerHTML = rec.map(session => {
        const ex = (session.exercises||[]).filter(e => e.exercise_id === id);
        const allWork = ex.flatMap(item => (item.sets||[]).filter(s => s.set_type==='working' || s.set_type==='backoff'));
        const sets = allWork.length ? allWork.map(s => `<span class="work-token">${escapeHtml(setToken(s))}</span>`).join(' ') : '<span class="no-sets">Keine dokumentierten Arbeitssätze</span>';
        const dayName = session.day === 'Lower' ? 'Lower' : `${intensityName[session.intensity] || ''} ${session.day || ''}`.trim();
        return `<tr><td>${escapeHtml(dateFmt(session.date))}</td><td>${escapeHtml(dayName || session.title || '–')}</td><td class="sets-cell">${sets}</td></tr>`;
    }).join('') || '<tr><td colspan="3" class="empty">Keine Einträge vorhanden.</td></tr>';
}
function renderProgress() {
    const id = exerciseSelect.value;
    const rows = sessions.filter(s=>(s.exercises||[]).some(e=>e.exercise_id===id)).sort((a,b)=>a.date.localeCompare(b.date));
    const rec = rows.map(s=>({date:s.date,...bestFor(s,id)}));
    const values = rec.flatMap(x=>[x.weight,x.left,x.right]).filter(x=>number(x)!==null);
    document.querySelector('#topWeight').textContent = values.length ? `${showNumber(Math.max(...values))} kg` : '–';
    document.querySelector('#exerciseSessions').textContent = String(rows.length);
    document.querySelector('#lastTrained').textContent = rows.length ? dateFmt(rows[rows.length-1].date) : '–';
    renderExerciseHistory(rows,id);
    if (chart) {chart.destroy(); chart=null;}
    const valid = rec.filter(x=>[x.weight,x.left,x.right].some(y=>number(y)!==null));
    if (!window.Chart || !valid.length) {document.querySelector('#progressChart').classList.add('hide');document.querySelector('#chartError').classList.remove('hide'); return;}
    document.querySelector('#progressChart').classList.remove('hide');document.querySelector('#chartError').classList.add('hide');
    const withData = (key,color,label)=>({label,data:valid.map(r=>r[key]),borderColor:color,backgroundColor:color,spanGaps:false,tension:.25,pointRadius:4,pointHoverRadius:6,borderWidth:2.5});
    const datasets = [];
    if (valid.some(x=>number(x.weight)!==null)) datasets.push(withData('weight','#a3e635','Arbeitsgewicht'));
    if (valid.some(x=>number(x.left)!==null)) datasets.push(withData('left','#70c9ff','Links'));
    if (valid.some(x=>number(x.right)!==null)) datasets.push(withData('right','#ffd38a','Rechts'));
    chart = new Chart(document.querySelector('#progressChart'),{
        type:'line',data:{labels:valid.map(x=>dateFmt(x.date)),datasets},
        options:{responsive:true,maintainAspectRatio:false,interaction:{mode:'index',intersect:false},plugins:{legend:{display:datasets.length>1,labels:{color:'#a8b6cb'}},tooltip:{callbacks:{afterBody:items=>{const r=valid[items[0]?.dataIndex];return r?.reps!=null?`Top-Set: ${r.reps} Wdh`:'';}}}},scales:{x:{grid:{display:false},ticks:{color:'#93a4ba',maxTicksLimit:7,maxRotation:0}},y:{beginAtZero:false,grid:{color:'#293647'},ticks:{color:'#93a4ba'},title:{display:true,text:'kg (wie geloggt)',color:'#93a4ba'}}}}
    });
}
exerciseSelect.addEventListener('change',renderProgress);

const list = document.querySelector('#sessionList');
const more = document.querySelector('#loadMore');
const typeFilter = document.querySelector('#typeFilter');
const dayFilter = document.querySelector('#dayFilter');
const muscleFilter = document.querySelector('#muscleFilter');
const historyExerciseFilter = document.querySelector('#historyExerciseFilter');
const orderFilter = document.querySelector('#orderFilter');
const resetFilters = document.querySelector('#resetFilters');
let visible = 12;
const sortedSessions = [...sessions].sort((a,b)=>b.date.localeCompare(a.date) || a.id.localeCompare(b.id));

const usedGroups = [...new Set(sortedEx.map(ex=>ex.muscle_group).filter(Boolean))].sort((a,b)=>(muscleNames[a] || a).localeCompare(muscleNames[b] || b,'de'));
for (const group of usedGroups) {
    const opt = document.createElement('option'); opt.value = group; opt.textContent = muscleNames[group] || group;
    muscleFilter.appendChild(opt);
}
function updateExerciseFilter() {
    const current = historyExerciseFilter.value;
    const eligible = sortedEx.filter(ex=>!muscleFilter.value || ex.muscle_group===muscleFilter.value);
    historyExerciseFilter.replaceChildren(new Option('Alle Übungen',''));
    for (const ex of eligible) historyExerciseFilter.add(new Option(ex.name,ex.id));
    historyExerciseFilter.value = eligible.some(ex=>ex.id===current) ? current : '';
}
updateExerciseFilter();

function setTable(sets) {
    if (!sets?.length) return '<div class="raw">Keine eindeutig auslesbaren Sätze vorhanden.</div>';
    return `<table class="set-table"><thead><tr><th>#</th><th>Typ</th><th>kg</th><th>Wdh.</th><th>RIR</th><th>Notiz</th></tr></thead><tbody>${sets.map((s,i)=>{
        const weight = number(s.weight_kg)!==null ? showNumber(s.weight_kg) : (number(s.weight_left_kg)!==null || number(s.weight_right_kg)!==null ? `L ${showNumber(s.weight_left_kg)} / R ${showNumber(s.weight_right_kg)}` : '–');
        const reps = (s.reps_left!=null || s.reps_right!=null) ? `L ${showNumber(s.reps_left)} / R ${showNumber(s.reps_right)}` : showNumber(s.reps);
        const rir = s.rir_min!=null ? (s.rir_max!=null && s.rir_max!==s.rir_min ? `${showNumber(s.rir_min)}–${showNumber(s.rir_max)}` : showNumber(s.rir_min)) : '–';
        const note=[s.duration_seconds!=null?`${showNumber(s.duration_seconds)} s`:'',s.annotation||'',s.extra_reps?`+${showNumber(s.extra_reps)} ${s.extra_reps_kind||'Wdh'}`:''].filter(Boolean).join(' · ');
        return `<tr class="${s.set_type==='working'?'working':''}"><td>${i+1}</td><td>${escapeHtml(s.set_type||'–')}</td><td>${escapeHtml(weight)}</td><td>${escapeHtml(reps)}</td><td>${escapeHtml(rir)}</td><td>${escapeHtml(note||'–')}</td></tr>`;
    }).join('')}</tbody></table>`;
}
function sessionHtml(s) {
    const intensity = s.intensity||'none';
    const numEx = (s.exercises || []).length;
    return `<details class="session"><summary><span class="date">${escapeHtml(dateFmt(s.date))}</span><span class="session-title">${escapeHtml(s.title || s.day || 'Training')}<span class="session-info">${numEx} Übung${numEx===1?'':'en'}</span></span><span class="badges"><span class="tag">${escapeHtml(s.day||'–')}</span>${s.intensity?`<span class="tag ${escapeHtml(intensity)}">${escapeHtml(intensityName[intensity]||intensity)}</span>`:''}${s.program?`<span class="tag">${escapeHtml(s.program)}</span>`:''}</span></summary><div class="details">${(s.exercises||[]).map(ex=>{
        const name=byId[ex.exercise_id]?.name || ex.exercise_id;
        return `<div class="exercise-card"><div class="exercise-name">${escapeHtml(name)}</div>${setTable(ex.sets)}<details><summary class="raw">Originalnotiz anzeigen${(ex.flags||[]).length?' · ⚑ markiert':''}</summary><div class="raw">${escapeHtml(ex.raw||'')} ${ex.flags?.length?`<div>Parsing-Hinweise: ${escapeHtml(ex.flags.join(', '))}</div>`:''}</div></details></div>`;
    }).join('')}${s.notes?`<p class="raw">${escapeHtml(Array.isArray(s.notes)?s.notes.join(' · '):s.notes)}</p>`:''}</div></details>`;
}
function matchesType(s) {
    switch (typeFilter.value) {
        case 'hard_a': return s.day==='A' && s.intensity==='hard';
        case 'hard_b': return s.day==='B' && s.intensity==='hard';
        case 'mod_a': return s.day==='A' && s.intensity==='moderate';
        case 'mod_b': return s.day==='B' && s.intensity==='moderate';
        case 'lower': return s.day==='Lower';
        default: return true;
    }
}
function matchesMuscleAndExercise(s) {
    return (s.exercises || []).some(e =>
        (!historyExerciseFilter.value || e.exercise_id===historyExerciseFilter.value) &&
        (!muscleFilter.value || byId[e.exercise_id]?.muscle_group===muscleFilter.value)
    );
}
function renderSessions() {
    const day = dayFilter.value;
    const filtered = sortedSessions.filter(s =>
        matchesType(s) && (!day || s.day===day) &&
        (!muscleFilter.value && !historyExerciseFilter.value || matchesMuscleAndExercise(s))
    );
    if (orderFilter.value === 'asc') filtered.reverse();
    list.innerHTML = filtered.length ? filtered.slice(0,visible).map(sessionHtml).join('') : '<div class="empty">Keine Einheiten für diese Filterkombination.</div>';
    document.querySelector('#resultsCount').textContent = `${filtered.length} von ${sessions.length} Einheiten`;
    more.classList.toggle('hide',filtered.length<=visible);
    const active=[typeFilter,dayFilter,muscleFilter,historyExerciseFilter].filter(el=>el.value).map(el=>el.selectedOptions[0].textContent);
    document.querySelector('#filterCaption').textContent = active.length ? `Aktiv: ${active.join(' · ')}` : 'Ungefilterte Übersicht';
    resetFilters.disabled = !active.length && orderFilter.value === 'desc';
}
function filtersChanged() {visible = 12; renderSessions();}
[typeFilter,dayFilter,historyExerciseFilter,orderFilter].forEach(el=>el.addEventListener('change',filtersChanged));
muscleFilter.addEventListener('change',()=>{updateExerciseFilter();filtersChanged();});
resetFilters.addEventListener('click',()=>{
    typeFilter.value='';dayFilter.value='';muscleFilter.value='';orderFilter.value='desc';
    updateExerciseFilter();historyExerciseFilter.value=''; filtersChanged();
});
more.addEventListener('click',()=>{visible+=12;renderSessions();});
document.querySelector('#showExerciseInJournal').addEventListener('click',()=>{
    typeFilter.value='';dayFilter.value='';muscleFilter.value='';orderFilter.value='desc';
    updateExerciseFilter();historyExerciseFilter.value=exerciseSelect.value;
    filtersChanged();document.querySelector('#trainingHistory').scrollIntoView({behavior:'smooth'});
});
renderSessions();
// Das Chart-Script laedt extern; die Satzhistorie funktioniert auch ohne Chart.js.
renderProgress();
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js" onload="renderProgress()" onerror="renderProgress()"></script>
</body>
</html>
