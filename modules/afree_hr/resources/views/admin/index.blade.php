@extends('afree::layouts.app')

@section('page_title', 'Administration RH | Afree-ERP')
@section('content')
<style>
.hr-admin-head{display:flex;justify-content:space-between;gap:1rem;align-items:flex-start;flex-wrap:wrap;margin-bottom:1rem}.hr-admin-head p{max-width:55rem}
.hr-admin-tabs{display:flex;gap:.45rem;overflow:auto;padding:.35rem 0 1rem}.hr-admin-tabs button{white-space:nowrap}.hr-admin-tabs button[aria-selected=true]{background:#173d5e}
.hr-admin-panel{display:none}.hr-admin-panel[aria-hidden=false]{display:block}.hr-admin-card{background:#fff;border:1px solid var(--line);border-radius:.8rem;padding:1rem;margin:0 0 1rem;min-width:0}.hr-admin-card h2{margin-bottom:.2rem}.hr-admin-card>p{margin-top:.2rem}
.hr-admin-form{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,190px),1fr));gap:.15rem .8rem;align-items:end;margin:1rem 0}.hr-admin-form label{margin:0}.hr-admin-form input,.hr-admin-form select,.hr-admin-form textarea{width:100%;border:1px solid var(--line);border-radius:.45rem;padding:.57rem;background:#fff;color:var(--ink);font:inherit}.hr-admin-form textarea{min-height:2.7rem}.hr-admin-form .check{display:flex;align-items:center;gap:.5rem;min-height:2.8rem}.hr-admin-form .check input{width:auto}.hr-admin-form .wide{grid-column:1/-1}.hr-admin-form .hr-admin-buttons{display:flex;gap:.45rem;flex-wrap:wrap;align-items:center;grid-column:1/-1;margin-top:.4rem}
.hr-admin-table{overflow:auto;border:1px solid var(--line);border-radius:.65rem}.hr-admin-table table{width:100%;border-collapse:collapse;background:#fff}.hr-admin-table th,.hr-admin-table td{padding:.65rem .7rem;text-align:left;border-bottom:1px solid var(--line);vertical-align:top}.hr-admin-table th{white-space:nowrap;background:#f1f6fa;font-size:.82rem}.hr-admin-table tr:last-child td{border-bottom:0}.hr-admin-table td:last-child{white-space:nowrap}.hr-admin-table button{font-size:.84rem;margin:.1rem}.hr-admin-status{min-height:1.5rem;margin:.35rem 0;color:#34556e}.hr-admin-status[data-error=true]{color:#922d24}.hr-admin-status[data-ok=true]{color:#28634e}.hr-admin-empty{padding:1rem;color:var(--muted)}.hr-admin-muted{font-size:.88rem;color:var(--muted)}.hr-admin-split{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr));gap:1rem}.hr-admin-dialog{max-width:min(36rem,calc(100% - 2rem));width:100%;border:1px solid var(--line);border-radius:.8rem;padding:1.1rem}.hr-admin-dialog::backdrop{background:#10233799}.hr-admin-dialog form{display:grid;gap:.65rem}.hr-admin-dialog label{margin:0}.hr-admin-dialog input,.hr-admin-dialog textarea{width:100%;padding:.6rem;border:1px solid var(--line);border-radius:.45rem}.hr-admin-dialog textarea{min-height:5rem}
@media(max-width:600px){.hr-admin-tabs{margin-inline:-.25rem}.hr-admin-card{padding:.8rem}.hr-admin-form{grid-template-columns:1fr}}
</style>

<header class="hr-admin-head">
    <div><div class="eyebrow">Ressources humaines</div><h1>Administration RH</h1><p>Gérez les dossiers du personnel, les postes, les contrats, les équipes, les congés et les pointages depuis cette page.</p></div>
    <a class="btn secondary" href="{{ route('hr.employees.index') }}">Consulter le personnel</a>
</header>

<nav class="hr-admin-tabs" aria-label="Rubriques RH" role="tablist">
    <button type="button" role="tab" aria-selected="true" data-hr-tab="employees">Personnel</button>
    <button type="button" role="tab" aria-selected="false" data-hr-tab="positions">Postes</button>
    <button type="button" role="tab" aria-selected="false" data-hr-tab="contracts">Contrats</button>
    <button type="button" role="tab" aria-selected="false" data-hr-tab="structure">Départements et équipes</button>
    <button type="button" role="tab" aria-selected="false" data-hr-tab="leaves">Congés</button>
    <button type="button" role="tab" aria-selected="false" data-hr-tab="attendance">Pointages</button>
</nav>

<section class="hr-admin-panel" role="tabpanel" data-hr-panel="employees" aria-hidden="false">
    <article class="hr-admin-card" data-hr-resource="employees">
        <h2>Dossiers du personnel</h2><p>La suppression clôt le dossier du salarié et ses contrats actifs.</p><div class="hr-admin-status" role="status" data-message></div>
        <form class="hr-admin-form" data-resource-form>
            <input type="hidden" name="id">
            <label>Matricule<input name="employee_number" maxlength="40" required></label><label>Prénom<input name="first_name" maxlength="100" required></label><label>Nom<input name="last_name" maxlength="100" required></label>
            <label>E-mail<input type="email" name="email" maxlength="190"></label><label>Téléphone<input name="phone" maxlength="40"></label><label>Date d’embauche<input type="date" name="hire_date" required></label>
            <label>Date de naissance<input type="date" name="birth_date"></label><label>Genre<input name="gender" maxlength="20"></label><label>Poste<select name="job_position_id"><option value="">Aucun poste</option></select></label>
            <label>Compte utilisateur (ID)<input type="number" name="user_id" min="1"></label><label class="wide">Adresse<input name="address" maxlength="255"></label><label class="wide">Notes<textarea name="notes" maxlength="10000"></textarea></label>
            <div class="hr-admin-buttons"><button type="submit" data-create-button>Créer le dossier</button><button type="button" class="secondary" data-cancel-edit hidden>Annuler la modification</button></div>
        </form><div class="hr-admin-table" data-table></div>
    </article>
</section>

<section class="hr-admin-panel" role="tabpanel" data-hr-panel="positions" aria-hidden="true">
    <article class="hr-admin-card" data-hr-resource="positions"><h2>Postes</h2><p>La suppression désactive le poste et conserve les dossiers qui y sont liés.</p><div class="hr-admin-status" role="status" data-message></div>
        <form class="hr-admin-form" data-resource-form><input type="hidden" name="id"><label>Code<input name="code" maxlength="40" required></label><label>Intitulé<input name="title" maxlength="150" required></label><label class="wide">Description<textarea name="description" maxlength="5000"></textarea></label><label class="check"><input type="checkbox" name="active" checked> Poste actif</label><div class="hr-admin-buttons"><button type="submit" data-create-button>Créer le poste</button><button type="button" class="secondary" data-cancel-edit hidden>Annuler</button></div></form>
        <div class="hr-admin-table" data-table></div>
    </article>
</section>

<section class="hr-admin-panel" role="tabpanel" data-hr-panel="contracts" aria-hidden="true">
    <article class="hr-admin-card" data-hr-resource="contracts"><h2>Contrats</h2><p>Un contrat supprimé est marqué comme annulé. Les documents restent dans le stockage privé du module.</p><div class="hr-admin-status" role="status" data-message></div>
        <form class="hr-admin-form" data-resource-form><input type="hidden" name="id"><label>Employé<select name="employee_id" required><option value="">Choisir un employé</option></select></label><label>Numéro<input name="contract_number" maxlength="50" required></label><label>Type<select name="contract_type" required><option value="permanent">Permanent</option><option value="fixed_term">À durée déterminée</option><option value="temporary">Temporaire</option><option value="internship">Stage</option><option value="consulting">Consultance</option></select></label>
            <label>Date de début<input type="date" name="start_date" required></label><label>Date de fin<input type="date" name="end_date"></label><label>Salaire<input type="number" name="salary" min="0" step="0.01"></label><label>Devise (code ISO)<input name="currency" maxlength="3" value="XAF" required></label><label>Statut<select name="status"><option value="draft">Brouillon</option><option value="active">Actif</option><option value="ended">Terminé</option><option value="cancelled">Annulé</option></select></label>@if($capabilities['contracts.upload_document'])<label>Document (PDF, image ou Word)<input type="file" name="document" accept=".pdf,.png,.jpg,.jpeg,.doc,.docx"></label>@endif<label class="wide">Notes<textarea name="notes" maxlength="10000"></textarea></label><div class="hr-admin-buttons"><button type="submit" data-create-button>Créer le contrat</button><button type="button" class="secondary" data-cancel-edit hidden>Annuler</button></div></form>
        <div class="hr-admin-table" data-table></div>
    </article>
</section>

<section class="hr-admin-panel" role="tabpanel" data-hr-panel="structure" aria-hidden="true">
    <div class="hr-admin-split">
        <article class="hr-admin-card" data-hr-resource="departments"><h2>Départements</h2><p>Un département supprimé est archivé.</p><div class="hr-admin-status" role="status" data-message></div>
            <form class="hr-admin-form" data-resource-form><input type="hidden" name="id"><label>Nom<input name="name" maxlength="150" required></label><label>Responsable (ID utilisateur)<input type="number" name="manager_user_id" min="1"></label><label class="wide">Description<textarea name="description" maxlength="5000"></textarea></label><div class="hr-admin-buttons"><button type="submit" data-create-button>Créer le département</button><button type="button" class="secondary" data-cancel-edit hidden>Annuler</button></div></form><div class="hr-admin-table" data-table></div>
        </article>
        <article class="hr-admin-card" data-hr-resource="teams"><h2>Équipes</h2><p>Associez une équipe à un département puis, si besoin, à un responsable.</p><div class="hr-admin-status" role="status" data-message></div>
            <form class="hr-admin-form" data-resource-form><input type="hidden" name="id"><label>Département<select name="department_id" required><option value="">Choisir un département</option></select></label><label>Nom<input name="name" maxlength="150" required></label><label>Responsable (ID utilisateur)<input type="number" name="lead_user_id" min="1"></label><label class="wide">Description<textarea name="description" maxlength="5000"></textarea></label><div class="hr-admin-buttons"><button type="submit" data-create-button>Créer l’équipe</button><button type="button" class="secondary" data-cancel-edit hidden>Annuler</button></div></form><div class="hr-admin-table" data-table></div>
        </article>
    </div>
</section>

<section class="hr-admin-panel" role="tabpanel" data-hr-panel="leaves" aria-hidden="true">
    <div class="hr-admin-split">
        <article class="hr-admin-card" data-hr-resource="leaveTypes"><h2>Types de congé</h2><p>La suppression archive le type pour préserver l’historique.</p><div class="hr-admin-status" role="status" data-message></div>
            <form class="hr-admin-form" data-resource-form><input type="hidden" name="id"><label>Code<input name="code" maxlength="30" required></label><label>Nom<input name="name" maxlength="120" required></label><label>Jours annuels<input type="number" name="annual_days" min="0" max="65535" value="0"></label><label>Statut<select name="status"><option value="active">Actif</option><option value="archived">Archivé</option></select></label><label class="check"><input type="checkbox" name="is_paid" checked> Congé payé</label><label class="check"><input type="checkbox" name="requires_approval" checked> Approbation obligatoire</label><div class="hr-admin-buttons"><button type="submit" data-create-button>Créer le type</button><button type="button" class="secondary" data-cancel-edit hidden>Annuler</button></div></form><div class="hr-admin-table" data-table></div>
        </article>
        <article class="hr-admin-card" data-hr-resource="balances"><h2>Soldes de congé</h2><p>Créer ou modifier le plafond disponible pour un employé, un type et une année.</p><div class="hr-admin-status" role="status" data-message></div>
            <form class="hr-admin-form" data-resource-form><input type="hidden" name="id"><label>Employé<select name="employee_id" required><option value="">Choisir un employé</option></select></label><label>Type de congé<select name="leave_type_id" required><option value="">Choisir un type actif</option></select></label><label>Année<input type="number" name="year" min="2000" max="9999" value="{{ now()->year }}" required></label><label>Jours disponibles<input type="number" name="available_days" min="0" step="1" required></label><div class="hr-admin-buttons"><button type="submit" data-create-button>Enregistrer le solde</button><button type="button" class="secondary" data-cancel-edit hidden>Annuler</button></div></form><div class="hr-admin-table" data-table></div>
        </article>
    </div>
    <article class="hr-admin-card" data-hr-resource="leaves"><h2>Demandes de congé</h2><p>Les actions disponibles dépendent de votre périmètre et de vos autorisations RH.</p><div class="hr-admin-status" role="status" data-message></div>
        <form class="hr-admin-form" data-resource-form><input type="hidden" name="id"><label>Employé<select name="employee_id"><option value="">Mon dossier (si lié au compte)</option></select></label><label>Type de congé<select name="leave_type_id" required><option value="">Choisir un type actif</option></select></label><label>Début<input type="date" name="starts_on" required></label><label>Fin<input type="date" name="ends_on" required></label><label class="wide">Motif<textarea name="reason" maxlength="2000"></textarea></label><div class="hr-admin-buttons"><button type="submit" data-create-button>Créer la demande</button><button type="button" class="secondary" data-cancel-edit hidden>Annuler</button></div></form><div class="hr-admin-table" data-table></div>
    </article>
</section>

<section class="hr-admin-panel" role="tabpanel" data-hr-panel="attendance" aria-hidden="true">
    <article class="hr-admin-card"><h2>Pointages</h2><p>Le pointage manuel est réservé aux rôles autorisés. Les corrections restent tracées dans l’historique.</p><div class="hr-admin-status" role="status" data-attendance-message></div>
        <form class="hr-admin-form" id="attendance-actions"><label>Employé (ID, facultatif pour votre dossier)<input name="employee_id" placeholder="UUID du dossier"></label><div class="hr-admin-buttons"><button type="button" data-attendance-action="check-in">Pointer l’arrivée</button><button type="button" class="secondary" data-attendance-action="check-out">Pointer le départ</button></div></form>
        <form class="hr-admin-form" id="attendance-filters"><label>Employé (ID, facultatif)<input name="employee_id" placeholder="UUID du dossier"></label><label>Du<input name="from" type="date"></label><label>Au<input name="to" type="date"></label><div class="hr-admin-buttons"><button type="submit">Afficher les pointages</button></div></form><div class="hr-admin-table" id="attendance-table"></div>
    </article>
</section>

<dialog class="hr-admin-dialog" id="attendance-correction-dialog"><form id="attendance-correction-form"><input type="hidden" name="id"><h2>Corriger le pointage</h2><label>Arrivée<input name="check_in_at" type="datetime-local"></label><label>Départ<input name="check_out_at" type="datetime-local"></label><label>Motif obligatoire<textarea name="reason" maxlength="500" required></textarea></label><div class="hr-admin-buttons"><button type="submit">Enregistrer la correction</button><button type="button" class="secondary" data-close-dialog>Fermer</button></div></form></dialog>
<dialog class="hr-admin-dialog" id="team-members-dialog"><form id="team-members-form"><input type="hidden" name="team_id"><h2>Membres de l’équipe</h2><div class="hr-admin-status" role="status" data-members-message></div><label>ID utilisateur à ajouter<input type="number" name="user_id" min="1"></label><div class="hr-admin-buttons"><button type="submit">Ajouter le membre</button><button type="button" class="secondary" data-close-members>Fermer</button></div><div class="hr-admin-table" id="team-members-table"></div></form></dialog>

<script>
(() => {
    const api = '/api/v1/hr';
    const csrf = @json(csrf_token());
    const caps = @json($capabilities);
    const cache = {};
    const msg = (node, text, error = false) => { if (!node) return; node.textContent = text; node.dataset.error = error ? 'true' : 'false'; node.dataset.ok = text && !error ? 'true' : 'false'; };
    const request = async (path, options = {}) => {
        const response = await fetch(`${api}/${path}`, {credentials:'same-origin', ...options, headers:{Accept:'application/json','X-CSRF-TOKEN':csrf, ...(options.body instanceof FormData ? {} : {'Content-Type':'application/json'}), ...(options.headers || {})}});
        const body = response.status === 204 ? null : await response.json().catch(() => null);
        if (!response.ok) { const validation = body?.errors ? Object.values(body.errors).flat().join(' ') : ''; throw new Error(validation || body?.title || body?.message || `Erreur ${response.status}`); }
        return body;
    };
    const listOf = body => Array.isArray(body?.data) ? body.data : Array.isArray(body?.data?.data) ? body.data.data : Array.isArray(body) ? body : [];
    const printable = value => value === null || value === undefined || value === '' ? '—' : String(value);
    const configurations = {
        employees:{path:'employees', read:'employees.read', create:'employees.create', update:'employees.update', remove:'employees.delete', method:'PATCH', columns:[['Matricule',r=>r.employee_number],['Nom',r=>`${r.first_name || ''} ${r.last_name || ''}`.trim()],['Poste',r=>r.position?.title || r.job_position_id],['E-mail',r=>r.email],['Statut',r=>r.status]], removed:'Le dossier employé sera clôturé avec la date du jour. Confirmer ?'},
        positions:{path:'positions', read:'positions.read', create:'positions.create', update:'positions.update', remove:'positions.delete', method:'PATCH', columns:[['Code',r=>r.code],['Poste',r=>r.title],['Actif',r=>r.active ? 'Oui' : 'Non']]},
        contracts:{path:'contracts', read:'contracts.read', create:'contracts.create', update:'contracts.update', remove:'contracts.delete', method:'PATCH', columns:[['Numéro',r=>r.contract_number],['Employé',r=>r.employee ? `${r.employee.first_name} ${r.employee.last_name}` : r.employee_id],['Type',r=>r.contract_type],['Période',r=>`${r.start_date || '—'} → ${r.end_date || '—'}`],['Statut',r=>r.status]], removed:'Ce contrat sera annulé. Confirmer ?'},
        departments:{path:'departments', read:'departments.read', create:'departments.create', update:'departments.update', remove:'departments.delete', method:'PUT', columns:[['Département',r=>r.name],['Responsable',r=>r.managerUserId || r.manager_user_id],['État',r=>r.deleted ? 'Archivé' : 'Actif']]},
        teams:{path:'teams', read:'teams.read', create:'teams.create', update:'teams.update', remove:'teams.delete', method:'PUT', columns:[['Équipe',r=>r.name],['Département',r=>r.department_id],['Responsable',r=>r.lead_user_id]]},
        leaveTypes:{path:'leave-types', read:'leaveTypes.read', create:'leaveTypes.create', update:'leaveTypes.update', remove:'leaveTypes.delete', method:'PUT', columns:[['Code',r=>r.code],['Type',r=>r.name],['Jours/an',r=>r.annual_days],['Payé',r=>r.is_paid ? 'Oui' : 'Non'],['État',r=>r.status]], removed:'Ce type sera archivé. Confirmer ?'},
        balances:{path:'leave-balances', read:'balances.read', create:'balances.create', update:'balances.update', remove:'balances.delete', method:'PUT', columns:[['Employé',r=>r.employee_id],['Type',r=>r.leave_type_id],['Année',r=>r.year],['Disponibles',r=>r.available_days],['En attente',r=>r.pending_days]], upsert:true, removed:'Supprimer ce solde ?'},
        leaves:{path:'leaves', read:'leaves.read', create:'leaves.create', update:'leaves.update', remove:'leaves.delete', method:'PATCH', columns:[['Employé',r=>r.employee_id],['Période',r=>`${r.starts_on || '—'} → ${r.ends_on || '—'}`],['Jours',r=>r.days],['Statut',r=>r.status]], removed:'Annuler cette demande de congé ?'},
    };

    function resetForm(card) {
        const form = card.querySelector('[data-resource-form]'); form.reset(); form.elements.id.value = '';
        const submit = form.querySelector('[data-create-button]'); if (submit) submit.textContent = submit.dataset.defaultLabel || submit.textContent;
        form.querySelectorAll('[data-cancel-edit]').forEach(button => button.hidden = true);
        form.querySelectorAll('select[name="employee_id"]').forEach(select => select.disabled = false);
        const status = card.querySelector('[data-message]'); if (status) msg(status, '');
    }
    function setForm(card, row) {
        const form = card.querySelector('[data-resource-form]');
        for (const field of form.elements) {
            if (!field.name || field.name === 'document' || field.name === 'id') continue;
            const value = row[field.name] ?? (field.name === 'manager_user_id' ? row.managerUserId : undefined);
            if (field.type === 'checkbox') field.checked = Boolean(value);
            else field.value = value ?? '';
        }
        form.elements.id.value = row.id || '';
        form.querySelectorAll('[data-cancel-edit]').forEach(button => button.hidden = false);
        const submit = form.querySelector('[data-create-button]'); if (submit) submit.textContent = 'Enregistrer les modifications';
        if (card.dataset.hrResource === 'contracts') form.elements.employee_id.disabled = true;
        form.scrollIntoView({behavior:'smooth', block:'center'});
    }
    async function fillSelects() {
        const fetchList = async path => listOf(await request(path));
        const pairs = await Promise.allSettled([fetchList('positions'), fetchList('employees'), fetchList('departments'), fetchList('leave-types?status=active')]);
        const [positions, employees, departments, leaveTypes] = pairs.map(result => result.status === 'fulfilled' ? result.value : []);
        const populate = (selector, rows, label, include) => document.querySelectorAll(selector).forEach(select => {
            const first = select.options[0]; select.replaceChildren(first.cloneNode(true));
            for (const row of rows) { const option = document.createElement('option'); option.value = row.id; option.textContent = label(row); select.append(option); }
        });
        populate('[data-hr-resource="employees"] select[name="job_position_id"]', positions, r=>r.title);
        populate('[data-hr-resource="contracts"] select[name="employee_id"], [data-hr-resource="balances"] select[name="employee_id"], [data-hr-resource="leaves"] select[name="employee_id"]', employees, r=>`${r.employee_number} · ${r.first_name} ${r.last_name}`);
        populate('[data-hr-resource="teams"] select[name="department_id"]', departments, r=>r.name);
        populate('[data-hr-resource="balances"] select[name="leave_type_id"], [data-hr-resource="leaves"] select[name="leave_type_id"]', leaveTypes, r=>r.name);
    }
    function render(card, rows, config) {
        const name = card.dataset.hrResource, root = card.querySelector('[data-table]'); root.replaceChildren();
        const table = document.createElement('table'); const head = document.createElement('thead'); const headRow = document.createElement('tr');
        for (const [label] of config.columns) { const th=document.createElement('th'); th.textContent=label; headRow.append(th); }
        if (caps[config.update] || caps[config.remove] || (config.upsert && caps[config.update]) || (name==='employees' && caps['employees.rehire']) || (name==='teams' && caps['teamMembers.read']) || (name==='contracts' && caps['contracts.read_document']) || (name==='leaves' && caps['leaves.history'])) { const th=document.createElement('th'); th.textContent='Actions'; headRow.append(th); }
        head.append(headRow); table.append(head);
        const body=document.createElement('tbody');
        if (!rows.length) { const tr=document.createElement('tr'); const td=document.createElement('td'); td.colSpan=config.columns.length+1; td.className='hr-admin-empty'; td.textContent='Aucun résultat.'; tr.append(td); body.append(tr); }
        for (const row of rows) {
            const tr=document.createElement('tr');
            for (const [, value] of config.columns) { const td=document.createElement('td'); td.textContent=printable(value(row)); tr.append(td); }
            if (caps[config.update] || caps[config.remove] || (name==='employees' && caps['employees.rehire']) || (name==='teams' && caps['teamMembers.read']) || (name==='contracts' && caps['contracts.read_document']) || (name==='leaves' && caps['leaves.history'])) {
                const td=document.createElement('td');
                if (caps[config.update]) { const edit=document.createElement('button'); edit.type='button'; edit.className='secondary'; edit.textContent='Modifier'; edit.dataset.edit=row.id; edit.addEventListener('click',()=>setForm(card,row)); td.append(edit); }
                if (caps[config.remove] && !(row.status === 'cancelled' || row.status === 'archived' || row.status === 'ended' || row.deleted || row.active === false)) { const remove=document.createElement('button'); remove.type='button'; remove.className='danger'; remove.textContent=config.upsert?'Supprimer':(config.removed?.includes('archivé')?'Archiver':'Supprimer'); remove.addEventListener('click',()=>removeRow(card,row,config)); td.append(remove); }
                if (name==='employees' && row.status==='terminated' && caps['employees.rehire']) { const rehire=document.createElement('button'); rehire.type='button'; rehire.className='secondary'; rehire.textContent='Réembaucher'; rehire.addEventListener('click',()=>rehireEmployee(card,row)); td.append(rehire); }
                if (name==='teams' && caps['teamMembers.read']) { const members=document.createElement('button'); members.type='button'; members.className='secondary'; members.textContent='Membres'; members.addEventListener('click',()=>openTeamMembers(row)); td.append(members); }
                if (name==='contracts' && caps['contracts.read_document']) { const download=document.createElement('a'); download.className='btn secondary'; download.textContent='Document'; download.href=`${api}/contracts/${encodeURIComponent(row.id)}/document`; download.setAttribute('download',''); td.append(download); }
                if (name==='leaves' && caps['leaves.history']) { const history=document.createElement('a'); history.className='btn secondary'; history.textContent='Historique'; history.href=`/espace/afree_hr/leaves/${encodeURIComponent(row.id)}/history`; td.append(history); }
                if (config===configurations.leaves && row.status==='pending' && caps.leaves.approve) {
                    const approve=document.createElement('button'); approve.type='button'; approve.textContent='Approuver'; approve.addEventListener('click',()=>decideLeave(card,row,'approve')); td.append(approve);
                    const reject=document.createElement('button'); reject.type='button'; reject.className='secondary'; reject.textContent='Refuser'; reject.addEventListener('click',()=>decideLeave(card,row,'reject')); td.append(reject);
                }
                tr.append(td);
            }
            body.append(tr);
        }
        table.append(body); root.append(table);
    }
    async function loadResource(card) {
        const name=card.dataset.hrResource, config=configurations[name], status=card.querySelector('[data-message]');
        if (!caps[config.read]) { msg(status,'Votre rôle ne dispose pas du droit de lecture pour cette rubrique.',true); return; }
        try {
            const body=await request(config.path); const rows=listOf(body); cache[name]=rows; render(card,rows,config);
        } catch(error) { msg(status,error.message,true); }
    }
    async function saveResource(card, form) {
        const name=card.dataset.hrResource, config=configurations[name], status=card.querySelector('[data-message]');
        const editing=Boolean(form.elements.id.value); const action=editing?config.update:config.create;
        if (!caps[action]) { msg(status,'Votre rôle ne dispose pas du droit nécessaire pour cette action.',true); return; }
        const data={};
        for (const field of form.elements) {
            if (!field.name || field.name==='id' || field.name==='document' || field.type==='submit' || field.type==='button') continue;
            if (field.type==='checkbox') data[field.name]=field.checked;
            else if (field.name==='employee_id' && name==='leaves' && !field.value) continue;
            else if (field.name==='employee_id' && name==='contracts' && editing) continue;
            else if (field.type==='number') data[field.name]=field.value===''?null:Number(field.value);
            else data[field.name]=field.value===''?null:field.value;
        }
        if (name==='employees' && !editing) data.status='active';
        const id=form.elements.id.value;
        let path=config.path, method=editing?config.method:'POST';
        if (config.upsert) method='PUT';
        else if (editing) path+=`/${encodeURIComponent(id)}`;
        try {
            const result=await request(path,{method,body:JSON.stringify(data)});
            const contractId=editing?id:(result?.id || result?.data?.id);
            const file=form.elements.document?.files?.[0];
            if (name==='contracts' && file && contractId) { const payload=new FormData(); payload.append('document',file); await request(`contracts/${encodeURIComponent(contractId)}/document`,{method:'POST',body:payload}); }
            resetForm(card); msg(status,editing?'Modifications enregistrées.':'Enregistrement créé.'); await loadResource(card); await fillSelects();
        } catch(error) { msg(status,error.message,true); }
    }
    async function removeRow(card,row,config) {
        if (!caps[config.remove]) return;
        if (!window.confirm(config.removed || 'Confirmer la suppression ?')) return;
        try { await request(`${config.path}/${encodeURIComponent(row.id)}`,{method:'DELETE'}); msg(card.querySelector('[data-message]'),'Action enregistrée.'); await loadResource(card); await fillSelects(); }
        catch(error) { msg(card.querySelector('[data-message]'),error.message,true); }
    }
    async function rehireEmployee(card,row) {
        const suggested=new Date().toISOString().slice(0,10); const hireDate=window.prompt('Nouvelle date de reprise (AAAA-MM-JJ) :',suggested); if (!hireDate) return;
        try { await request(`employees/${encodeURIComponent(row.id)}/rehire`,{method:'POST',body:JSON.stringify({hire_date:hireDate})}); msg(card.querySelector('[data-message]'),'Réembauche enregistrée.'); await loadResource(card); }
        catch(error) { msg(card.querySelector('[data-message]'),error.message,true); }
    }
    async function decideLeave(card,row,decision) {
        let note=null;
        if (decision==='reject') { note=window.prompt('Motif du refus (obligatoire) :'); if (!note) return; }
        try { await request(`leaves/${encodeURIComponent(row.id)}/${decision}`,{method:'POST',body:JSON.stringify({decision_note:note})}); msg(card.querySelector('[data-message]'),decision==='approve'?'Demande approuvée.':'Demande refusée.'); await loadResource(card); }
        catch(error) { msg(card.querySelector('[data-message]'),error.message,true); }
    }
    document.querySelectorAll('[data-hr-tab]').forEach(tab=>tab.addEventListener('click',()=>{
        document.querySelectorAll('[data-hr-tab]').forEach(item=>item.setAttribute('aria-selected',String(item===tab)));
        document.querySelectorAll('[data-hr-panel]').forEach(panel=>panel.setAttribute('aria-hidden',String(panel.dataset.hrPanel!==tab.dataset.hrTab)));
    }));
    const hashTabs={'#personnel':'employees','#postes':'positions','#contrats':'contracts','#structure':'structure','#equipes':'structure','#conges':'leaves','#attendance':'attendance','#pointages':'attendance'};
    const requestedTab=hashTabs[window.location.hash];
    if(requestedTab)document.querySelector(`[data-hr-tab="${requestedTab}"]`)?.click();
    document.querySelectorAll('[data-hr-resource]').forEach(card=>{
        const name=card.dataset.hrResource, config=configurations[name], form=card.querySelector('[data-resource-form]');
        if (!caps[config.create] && !caps[config.update]) form.hidden=true;
        if (form) {
            const submit=form.querySelector('[data-create-button]'); if (submit) submit.dataset.defaultLabel=submit.textContent;
            form.querySelectorAll('[data-cancel-edit]').forEach(button=>button.addEventListener('click',()=>resetForm(card)));
            form.addEventListener('submit',event=>{event.preventDefault();saveResource(card,form);});
        }
        loadResource(card);
    });
    fillSelects();

    const attendanceMessage=document.querySelector('[data-attendance-message]');
    const attendanceTable=document.getElementById('attendance-table');
    const loadAttendance=async query=>{
        if (!caps['attendance.read']) { msg(attendanceMessage,'Votre rôle ne dispose pas du droit de lecture des pointages.',true); return; }
        try {
            const body=await request(`attendance${query ? `?${query}` : ''}`); const rows=listOf(body); attendanceTable.replaceChildren();
            const table=document.createElement('table'), head=document.createElement('thead'), hr=document.createElement('tr');
            for (const title of ['Date','Employé','Arrivée','Départ','État','Actions']) { const th=document.createElement('th'); th.textContent=title; hr.append(th); } head.append(hr); table.append(head);
            const tbody=document.createElement('tbody');
            if (!rows.length) { const tr=document.createElement('tr'),td=document.createElement('td'); td.colSpan=6; td.className='hr-admin-empty'; td.textContent='Aucun pointage trouvé.'; tr.append(td); tbody.append(tr); }
            for (const row of rows) { const tr=document.createElement('tr'); for (const val of [row.work_on,row.employee_id,row.check_in_local,row.check_out_local,row.status]) { const td=document.createElement('td'); td.textContent=printable(val); tr.append(td); }
                const td=document.createElement('td'); if (caps['attendance.correct']) { const button=document.createElement('button'); button.className='secondary'; button.type='button'; button.textContent='Corriger'; button.addEventListener('click',()=>openCorrection(row)); td.append(button); const history=document.createElement('button'); history.type='button'; history.className='secondary'; history.textContent='Historique'; history.addEventListener('click',()=>showCorrections(row)); td.append(history); } tr.append(td); tbody.append(tr); }
            table.append(tbody); attendanceTable.append(table); msg(attendanceMessage,`${rows.length} pointage(s) affiché(s).`);
        } catch(error) { msg(attendanceMessage,error.message,true); }
    };
    const filters=document.getElementById('attendance-filters');
    filters.addEventListener('submit',event=>{event.preventDefault(); const params=new URLSearchParams(new FormData(filters)); for (const [key,value] of [...params]) if (!value) params.delete(key); loadAttendance(params.toString());});
    document.querySelectorAll('[data-attendance-action]').forEach(button=>{
        if (!caps['attendance.write']) button.disabled=true;
        button.addEventListener('click',async()=>{const employeeId=document.querySelector('#attendance-actions [name="employee_id"]').value; const payload=employeeId?{employee_id:employeeId}:{}; try { await request(`attendance/${button.dataset.attendanceAction}`,{method:'POST',body:JSON.stringify(payload)}); msg(attendanceMessage,'Pointage enregistré.'); await loadAttendance(''); } catch(error) { msg(attendanceMessage,error.message,true); }});
    });
    const correctionDialog=document.getElementById('attendance-correction-dialog'), correctionForm=document.getElementById('attendance-correction-form');
    const localInput=value=>value ? new Date(value).toISOString().slice(0,16) : '';
    function openCorrection(row) { correctionForm.elements.id.value=row.id; correctionForm.elements.check_in_at.value=localInput(row.check_in_local); correctionForm.elements.check_out_at.value=localInput(row.check_out_local); correctionForm.elements.reason.value=''; correctionDialog.showModal(); }
    correctionForm.addEventListener('submit',async event=>{event.preventDefault();const id=correctionForm.elements.id.value, data={reason:correctionForm.elements.reason.value,check_in_at:correctionForm.elements.check_in_at.value?new Date(correctionForm.elements.check_in_at.value).toISOString():null,check_out_at:correctionForm.elements.check_out_at.value?new Date(correctionForm.elements.check_out_at.value).toISOString():null};try{await request(`attendance/${encodeURIComponent(id)}`,{method:'PATCH',body:JSON.stringify(data)});correctionDialog.close();msg(attendanceMessage,'Correction enregistrée dans l’historique.');await loadAttendance('');}catch(error){msg(attendanceMessage,error.message,true);}});
    document.querySelector('[data-close-dialog]').addEventListener('click',()=>correctionDialog.close());
    async function showCorrections(row) { try { const body=await request(`attendance/${encodeURIComponent(row.id)}/corrections`); const history=listOf(body); window.alert(history.length?history.map(item=>`${item.corrected_at}: ${item.reason}`).join('\n'):'Aucune correction enregistrée.'); } catch(error) { msg(attendanceMessage,error.message,true); } }
    if (!caps['attendance.write']) document.querySelector('#attendance-actions').hidden=true;
    loadAttendance('');

    const membersDialog=document.getElementById('team-members-dialog'), membersForm=document.getElementById('team-members-form'), membersTable=document.getElementById('team-members-table'), membersMessage=document.querySelector('[data-members-message]');
    async function openTeamMembers(team) { membersForm.elements.team_id.value=team.id; membersForm.elements.user_id.value=''; await loadTeamMembers(team.id); membersDialog.showModal(); }
    async function loadTeamMembers(teamId) {
        if (!caps['teamMembers.read']) return;
        try { const body=await request(`teams/${encodeURIComponent(teamId)}/members`), rows=listOf(body); membersTable.replaceChildren(); const table=document.createElement('table'), tbody=document.createElement('tbody');
            if (!rows.length) { const tr=document.createElement('tr'),td=document.createElement('td'); td.textContent='Aucun membre.'; tr.append(td); tbody.append(tr); }
            for (const member of rows) { const tr=document.createElement('tr'),td=document.createElement('td'); const userId=typeof member==='number' ? member : (member.user_id ?? member.id); td.textContent=member.name ? `${member.name} · ${userId}` : `Utilisateur ${userId}`; tr.append(td); if (caps['teamMembers.remove']) { const action=document.createElement('td'),button=document.createElement('button'); button.type='button'; button.className='danger'; button.textContent='Retirer'; button.addEventListener('click',async()=>{try{await request(`teams/${encodeURIComponent(teamId)}/members/${encodeURIComponent(userId)}`,{method:'DELETE'});await loadTeamMembers(teamId);}catch(error){msg(membersMessage,error.message,true);}}); action.append(button); tr.append(action); } tbody.append(tr); }
            table.append(tbody); membersTable.append(table); msg(membersMessage,'Liste des membres chargée.');
        } catch(error) { msg(membersMessage,error.message,true); }
    }
    if (!caps['teamMembers.add']) membersForm.querySelector('[type="submit"]').hidden=true;
    membersForm.addEventListener('submit',async event=>{event.preventDefault();const teamId=membersForm.elements.team_id.value,userId=membersForm.elements.user_id.value;if(!teamId||!userId)return;try{await request(`teams/${encodeURIComponent(teamId)}/members`,{method:'POST',body:JSON.stringify({user_id:Number(userId)})});membersForm.elements.user_id.value='';await loadTeamMembers(teamId);}catch(error){msg(membersMessage,error.message,true);}});
    document.querySelector('[data-close-members]').addEventListener('click',()=>membersDialog.close());
})();
</script>
@endsection
