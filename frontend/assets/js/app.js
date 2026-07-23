let currentUser = null;
let users = [];
let groups = [];
let files = [];
let manageableGroups = [];
let dashboardGroupUsers = [];
let dashboardActivity = [];
let auditLogs = [];
let selectedUserId = null;
let selectedUserGroups = [];
let selectedUserFilePermissions = new Set();
let chatSessions = [];
let selectedChatSessionId = null;
const FALLBACK_MESSAGE = 'No encontre informacion suficiente en los archivos cargados para responder esa pregunta.';
let previewState = {
  url: null,
  mime: '',
  title: '',
  page: 1,
  totalPages: null,
  zoom: 1,
  reference: null,
  pdfDoc: null,
};

document.addEventListener('DOMContentLoaded', async () => {
  requireToken();
  const session = await loadCurrentUser();
  if (!session) {
    return;
  }

  currentUser = session.user;
  hydrateSession(session);
  bindNavigation();
  bindUsersUi();
  bindGroupsUi();
  bindFilesUi();
  bindChatUi();
  bindReportsUi();
  bindPreviewUi();
  bindFilePickers();
  bindTableFilters();
  bindAuditUi();
  applyInitialView();

  if (currentUser.globalRole === 'superuser') {
    await refreshPhase2Data();
  } else {
    groups = session.groups || [];
    manageableGroups = groups.filter((group) => group.role === 'admin');
  }

  if (currentUser.globalRole === 'superuser' || manageableGroups.length > 0) {
    await refreshFiles();
  }
  await refreshDashboard();
  await refreshChatSessions();

  document.querySelector('[data-logout]').addEventListener('click', logout);
});

function hydrateSession(session) {
  const user = session.user;
  const canManageFiles = user.globalRole === 'superuser' || session.groups.some((group) => group.role === 'admin');
  document.querySelector('[data-user-name]').textContent = user.name;
  document.querySelector('[data-user-email]').textContent = user.email;
  document.querySelector('[data-user-role]').textContent = user.globalRole === 'superuser'
    ? 'Super usuario'
    : 'Usuario';
  const roleShort = document.querySelector('[data-role-short]');
  if (roleShort) {
    roleShort.textContent = user.globalRole === 'superuser' ? 'Super' : 'Base';
  }

  document.querySelectorAll('[data-home-dashboard]').forEach((item) => {
    item.hidden = !canManageFiles;
  });

  document.querySelectorAll('[data-superuser-only]').forEach((item) => {
    item.hidden = user.globalRole !== 'superuser';
  });

  document.querySelectorAll('[data-admin-files-only]').forEach((item) => {
    item.hidden = !canManageFiles;
  });

  document.querySelectorAll('[data-file-group-field]').forEach((item) => {
    item.hidden = user.globalRole !== 'superuser';
  });
}

function applyInitialView() {
  const homeButton = document.querySelector('[data-view-target="home"]');
  if (!homeButton || homeButton.hidden) {
    document.querySelector('[data-view-target="chat"]')?.click();
  }
}

function bindChatUi() {
  const form = document.querySelector('[data-chat-form]');
  const textarea = form?.querySelector('textarea[name="message"]');
  if (!form || !textarea) {
    return;
  }

  document.querySelector('[data-new-chat]').addEventListener('click', () => {
    selectedChatSessionId = null;
    renderChatMessages([]);
    renderChatSessions();
  });

  textarea.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault();
      form.requestSubmit();
    }
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const message = textarea.value.trim();
    if (!message) {
      return;
    }

    appendChatMessage('user', message, []);
    textarea.value = '';
    showChatThinking(true);

    try {
      const payload = {
        message,
        sessionId: selectedChatSessionId,
      };
      const response = await apiRequest('/chat/message', {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      selectedChatSessionId = response.sessionId;
      appendChatMessage('assistant', response.answer, response.references || []);
      await refreshChatSessions();
      showStatusInline('chat', '');
    } catch (error) {
      showStatusInline('chat', error.message);
    } finally {
      showChatThinking(false);
    }
  });
}

async function refreshChatSessions() {
  try {
    const response = await apiRequest('/chat/sessions');
    chatSessions = response.sessions || [];
    renderChatSessions();
  } catch (error) {
    showStatusInline('chat', error.message);
  }
}

function renderChatSessions() {
  const container = document.querySelector('[data-chat-sessions]');
  if (!container) {
    return;
  }
  container.innerHTML = '';
  if (!chatSessions.length) {
    container.innerHTML = '<p class="muted small">Sin conversaciones guardadas.</p>';
    return;
  }

  chatSessions.forEach((session) => {
    const item = document.createElement('button');
    item.type = 'button';
    item.className = `chat-session${Number(session.id) === Number(selectedChatSessionId) ? ' active' : ''}`;
    item.innerHTML = `<strong>${escapeHtml(session.title)}</strong><span>${formatDateTime(session.updated_at)}</span>`;
    item.addEventListener('click', () => loadChatSession(session.id));
    container.appendChild(item);
  });
}

async function loadChatSession(sessionId) {
  try {
    const response = await apiRequest(`/chat/sessions/${sessionId}`);
    selectedChatSessionId = sessionId;
    renderChatMessages(response.messages || []);
    renderChatSessions();
  } catch (error) {
    showStatusInline('chat', error.message);
  }
}

function renderChatMessages(messages) {
  const history = document.querySelector('[data-chat-history]');
  history.innerHTML = '';
  if (!messages.length) {
    history.innerHTML = '<p class="muted">Haz una pregunta sobre los archivos procesados disponibles para tus grupos.</p>';
    return;
  }
  messages.forEach((message) => appendChatMessage(message.role, message.content, message.references || []));
}

function appendChatMessage(role, content, references) {
  const history = document.querySelector('[data-chat-history]');
  const empty = history.querySelector('.muted');
  if (empty && history.children.length === 1) {
    history.innerHTML = '';
  }

  const fallback = isFallbackMessage(content);
  const displayContent = fallback ? FALLBACK_MESSAGE : content;
  const displayReferences = fallback ? [] : references;
  const item = document.createElement('article');
  item.className = `chat-message ${role}`;
  item.innerHTML = `<strong>${role === 'user' ? 'Tu' : 'SmartRAG'}</strong><p>${escapeHtml(displayContent).replaceAll('\n', '<br>')}</p>`;

  if (displayReferences && displayReferences.length) {
    const refs = document.createElement('div');
    refs.className = 'chat-references';
    displayReferences.forEach((reference, index) => {
      const button = document.createElement('button');
      button.type = 'button';
      const pages = reference.pageRange || reference.pageNumber;
      button.textContent = `Fuente ${index + 1}: ${reference.fileName}, v${reference.versionNumber}${pages ? `, pagina${String(pages).includes(',') || String(pages).includes('-') ? 's' : ''} ${pages}` : ''}`;
      button.title = reference.snippet || '';
      button.addEventListener('click', () => openReferencePreview(reference));
      refs.appendChild(button);
    });
    item.appendChild(refs);
  }

  history.appendChild(item);
  history.scrollTop = history.scrollHeight;
}

function isFallbackMessage(content) {
  return normalizeFallbackText(content).startsWith(normalizeFallbackText(FALLBACK_MESSAGE));
}

function normalizeFallbackText(value) {
  return String(value || '')
    .trim()
    .replaceAll('\n', ' ')
    .replace(/\s+/g, ' ')
    .replace(/[."'"]/g, '')
    .toLowerCase();
}

function showChatThinking(active) {
  const history = document.querySelector('[data-chat-history]');
  let thinking = history.querySelector('[data-thinking]');
  if (!active && thinking) {
    thinking.remove();
    return;
  }
  if (active && !thinking) {
    thinking = document.createElement('div');
    thinking.className = 'chat-message assistant';
    thinking.dataset.thinking = 'true';
    thinking.innerHTML = '<strong>SmartRAG</strong><p>Consultando archivos...</p>';
    history.appendChild(thinking);
    history.scrollTop = history.scrollHeight;
  }
}

function showStatusInline(area, message) {
  const element = document.querySelector(`[data-${area}-status]`);
  if (element) {
    element.textContent = message;
  }
}

function bindNavigation() {
  document.querySelectorAll('[data-view-target]').forEach((button) => {
    button.addEventListener('click', () => {
      if (button.hidden) {
        return;
      }

      const target = button.dataset.viewTarget;

      document.querySelectorAll('[data-view-target]').forEach((item) => {
        item.classList.toggle('active', item === button);
      });

      document.querySelectorAll('[data-view]').forEach((view) => {
        view.hidden = view.dataset.view !== target;
      });

      if (target === 'audit') {
        refreshAudit();
      }
      if (target === 'reports') {
        refreshReports();
      }
    });
  });
}

function bindAuditUi() {
  if (currentUser?.globalRole === 'superuser') {
    refreshAudit();
  }
}

async function refreshAudit() {
  const tbody = document.querySelector('[data-audit-table]');
  if (!tbody || currentUser?.globalRole !== 'superuser') {
    return;
  }

  try {
    const response = await apiRequest('/audit');
    auditLogs = response.logs || [];
    renderAudit(auditLogs);
    showStatusInline('audit', '');
  } catch (error) {
    showStatusInline('audit', error.message);
  }
}

function renderAudit(logs) {
  const tbody = document.querySelector('[data-audit-table]');
  tbody.innerHTML = '';
  const filteredLogs = filterByName(logs, 'audit');
  if (!filteredLogs.length) {
    tbody.innerHTML = '<tr><td colspan="6" class="muted">Sin eventos de auditoria.</td></tr>';
    return;
  }

  filteredLogs.forEach((log) => {
    const row = document.createElement('tr');
    row.innerHTML = `
      <td>${formatDateTime(log.created_at)}</td>
      <td>${escapeHtml(log.user_name || `Usuario ${log.user_id || ''}`)}</td>
      <td>${escapeHtml(log.action || '')}</td>
      <td>${escapeHtml(log.entity_type || '')}</td>
      <td>${escapeHtml(log.entity_id || '')}</td>
      <td><code>${escapeHtml(compactJson(log.metadata_json))}</code></td>
    `;
    tbody.appendChild(row);
  });
  labelResponsiveTables(tbody.closest('table'));
}

function compactJson(value) {
  if (!value) {
    return '';
  }
  try {
    return JSON.stringify(JSON.parse(value));
  } catch (error) {
    return String(value);
  }
}

function bindReportsUi() {
  document.querySelectorAll('[data-report-export]').forEach((button) => {
    button.addEventListener('click', async () => {
      await exportReport(button.dataset.reportExport);
    });
  });
}

function bindTableFilters() {
  document.querySelectorAll('[data-filter]').forEach((input) => {
    input.addEventListener('input', () => {
      const target = input.dataset.filter;
      if (target === 'users') {
        renderUsers();
      } else if (target === 'groups') {
        renderGroups();
      } else if (target === 'files') {
        renderFiles();
      } else if (target === 'audit') {
        renderAudit(auditLogs);
      }
    });
  });
}

async function refreshReports() {
  if (currentUser?.globalRole !== 'superuser' && manageableGroups.length === 0) {
    return;
  }
  if (!files.length) {
    await refreshFiles();
  }
  showStatusInline('reports', '');
}

async function exportReport(type) {
  try {
    await refreshReports();
    const report = await buildReport(type);
    if (!report.rows.length) {
      showStatusInline('reports', 'No hay datos para exportar en este reporte.');
      return;
    }
    downloadCsv(report.filename, report.headers, report.rows);
    showStatusInline('reports', 'Reporte generado correctamente.');
  } catch (error) {
    showStatusInline('reports', error.message);
  }
}

async function buildReport(type) {
  const visibleGroups = currentUser.globalRole === 'superuser' ? groups : manageableGroups;
  const groupById = new Map(visibleGroups.map((group) => [Number(group.id), group]));
  const visibleFiles = files.filter((file) => groupById.has(Number(file.group_id)));
  const today = new Date().toISOString().slice(0, 10);

  if (type === 'documents') {
    return {
      filename: `reporte_documentos_${today}.csv`,
      headers: ['ID', 'Nombre visible', 'Nombre original', 'Grupo', 'Version', 'Estado archivo', 'Estado vigencia', 'Responsable', 'Creado por', 'Fecha creacion', 'Fecha modificacion'],
      rows: visibleFiles.map((file) => [
        file.id,
        file.display_name,
        file.original_name,
        file.group_name,
        file.version_label || `V${file.version_number || 1}.0`,
        file.status,
        file.policy_status,
        file.policy_owner || '',
        file.created_by_name || '',
        formatDateTime(file.created_at),
        formatDateTime(file.updated_at),
      ]),
    };
  }

  if (type === 'expirations') {
    return {
      filename: `reporte_vigencias_${today}.csv`,
      headers: ['ID', 'Documento', 'Grupo', 'Version', 'Fecha validacion', 'Fecha caducidad', 'Estado vigencia', 'Estado archivo'],
      rows: visibleFiles.map((file) => [
        file.id,
        file.display_name,
        file.group_name,
        file.version_label || `V${file.version_number || 1}.0`,
        file.policy_effective_date || '',
        file.policy_expiration_date || 'NA',
        file.policy_status,
        file.status,
      ]),
    };
  }

  if (type === 'groups') {
    return {
      filename: `reporte_grupos_${today}.csv`,
      headers: ['ID', 'Grupo', 'Descripcion', 'Estado', 'Documentos', 'Creado por', 'Fecha creacion', 'Fecha modificacion'],
      rows: visibleGroups.map((group) => [
        group.id,
        group.name,
        group.description || '',
        group.active === false ? 'Inactivo' : 'Activo',
        visibleFiles.filter((file) => Number(file.group_id) === Number(group.id)).length,
        group.created_by_name || group.createdByName || '',
        formatDateTime(group.created_at || group.createdAt),
        formatDateTime(group.updated_at || group.updatedAt),
      ]),
    };
  }

  if (type === 'users') {
    ensureSuperuserReport();
    return {
      filename: `reporte_usuarios_${today}.csv`,
      headers: ['ID', 'Nombre', 'Correo', 'Rol global', 'Estado', 'Creado por', 'Fecha creacion', 'Fecha modificacion'],
      rows: users.map((user) => [
        user.id,
        user.name,
        user.email,
        user.globalRole === 'superuser' ? 'Super usuario' : 'Sin rol global',
        user.active ? 'Activo' : 'Inactivo',
        user.createdByName || '',
        formatDateTime(user.createdAt),
        formatDateTime(user.updatedAt),
      ]),
    };
  }

  if (type === 'activity') {
    ensureSuperuserReport();
    const logs = dashboardActivity.length ? dashboardActivity : await loadDashboardActivity();
    return {
      filename: `reporte_actividad_${today}.csv`,
      headers: ['Fecha', 'Usuario', 'Accion', 'Entidad', 'ID entidad', 'Detalle'],
      rows: logs.map((log) => [
        formatDateTime(log.created_at),
        log.user_name || `Usuario ${log.user_id || ''}`,
        actionLabel(log.action),
        log.entity_type || '',
        log.entity_id || '',
        compactJson(log.metadata_json),
      ]),
    };
  }

  throw new Error('Reporte no reconocido.');
}

function ensureSuperuserReport() {
  if (currentUser?.globalRole !== 'superuser') {
    throw new Error('Este reporte solo esta disponible para Super Usuario.');
  }
}

function downloadCsv(filename, headers, rows) {
  const csv = [headers, ...rows].map((row) => row.map(csvCell).join(',')).join('\r\n');
  const blob = new Blob([`\uFEFF${csv}`], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}

function csvCell(value) {
  const text = String(value ?? '').replaceAll('"', '""');
  return `"${text}"`;
}

function bindUsersUi() {
  const form = document.querySelector('[data-user-form]');
  const membershipForm = document.querySelector('[data-membership-form]');
  const permissionsButton = document.querySelector('[data-permissions-save]');

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const data = Object.fromEntries(new FormData(form).entries());
    const payload = {
      name: data.name.trim(),
      email: data.email.trim(),
      globalRole: data.globalRole,
      active: form.elements.active.checked,
    };
    if (data.password) {
      payload.password = data.password;
    }

    try {
      if (data.id) {
        await apiRequest(`/users/${data.id}`, { method: 'PUT', body: JSON.stringify(payload) });
        if (data.password) {
          await apiRequest(`/users/${data.id}/change-password`, {
            method: 'POST',
            body: JSON.stringify({ password: data.password }),
          });
        }
        showStatus('users', 'Usuario actualizado.');
      } else {
        if (!data.password) {
          showStatus('users', 'La contraseña es obligatoria al crear usuarios.');
          return;
        }
        await apiRequest('/users', { method: 'POST', body: JSON.stringify(payload) });
        showStatus('users', 'Usuario creado.');
      }

      resetUserForm();
      await refreshPhase2Data();
    } catch (error) {
      showStatus('users', error.message);
    }
  });

  document.querySelector('[data-user-form-reset]').addEventListener('click', resetUserForm);

  membershipForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!selectedUserId) {
      showStatus('users', 'Selecciona un usuario para asignar grupo.');
      return;
    }

    const data = Object.fromEntries(new FormData(membershipForm).entries());
    try {
      await apiRequest(`/users/${selectedUserId}/groups`, {
        method: 'POST',
        body: JSON.stringify({ groupId: Number(data.groupId), role: data.role }),
      });
      showStatus('users', 'Grupo asignado.');
      await loadSelectedUserGroups();
      await loadSelectedUserPermissions();
    } catch (error) {
      showStatus('users', error.message);
    }
  });

  permissionsButton?.addEventListener('click', saveSelectedUserPermissions);
}

function bindGroupsUi() {
  const form = document.querySelector('[data-group-form]');
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const data = Object.fromEntries(new FormData(form).entries());
    const payload = {
      name: data.name.trim(),
      description: data.description.trim(),
      active: form.elements.active.checked,
    };

    try {
      if (data.id) {
        await apiRequest(`/groups/${data.id}`, { method: 'PUT', body: JSON.stringify(payload) });
        showStatus('groups', 'Grupo actualizado.');
      } else {
        await apiRequest('/groups', { method: 'POST', body: JSON.stringify(payload) });
        showStatus('groups', 'Grupo creado.');
      }

      resetGroupForm();
      await refreshPhase2Data();
    } catch (error) {
      showStatus('groups', error.message);
    }
  });

  document.querySelector('[data-group-form-reset]').addEventListener('click', resetGroupForm);
}

async function refreshPhase2Data() {
  const [usersResponse, groupsResponse] = await Promise.all([
    apiRequest('/users'),
    apiRequest('/groups'),
  ]);

  users = usersResponse.users || [];
  groups = groupsResponse.groups || [];
  manageableGroups = groups.filter((group) => group.active);
  renderUsers();
  renderGroups();
  renderMembershipGroupOptions();
  renderFileGroupOptions();

  if (selectedUserId) {
    await loadSelectedUserGroups();
    await loadSelectedUserPermissions();
  }
}

function bindFilesUi() {
  const form = document.querySelector('[data-file-form]');
  if (!form) {
    return;
  }
  const fileInput = form.querySelector('[data-file-input]');
  const noExpiration = form.querySelector('[data-no-expiration]');

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!isUploadFormReady(form)) {
      showStatus('files', 'Completa archivo, version, fecha de validacion y vencimiento o sin caducidad.');
      return;
    }

    const formData = new FormData(form);
    formData.set('policy_owner', currentUser.name);
    try {
      setUploadBusy(form, true);
      const response = await apiRequest('/files/upload', { method: 'POST', body: formData });
      form.reset();
      form.elements.version_label.value = 'V1.0';
      updateFilePickerName(form.querySelector('[data-file-input]'));
      syncNoExpiration(form);
      updateUploadButtonState(form);
      showStatus('files', fileProcessingStatus(response, 'Archivo subido correctamente.'));
      await refreshFiles();
    } catch (error) {
      showStatus('files', error.message);
    } finally {
      setUploadBusy(form, false);
      updateUploadButtonState(form);
    }
  });

  form.addEventListener('input', () => updateUploadButtonState(form));
  form.addEventListener('change', () => updateUploadButtonState(form));
  noExpiration?.addEventListener('change', () => {
    syncNoExpiration(form);
    updateUploadButtonState(form);
  });
  fileInput?.addEventListener('change', () => updateUploadButtonState(form));
  syncNoExpiration(form);
  updateUploadButtonState(form);
}

function bindFilePickers(scope = document) {
  scope.querySelectorAll('[data-file-input]').forEach((input) => {
    input.addEventListener('change', () => updateFilePickerName(input));
    updateFilePickerName(input);
  });
}

function updateFilePickerName(input) {
  if (!input) {
    return;
  }
  const name = input.files && input.files.length ? input.files[0].name : 'Ningun archivo seleccionado';
  const label = input.closest('.file-picker')?.querySelector('[data-file-name]');
  if (label) {
    label.textContent = name;
  }
}

function syncNoExpiration(form) {
  const noExpiration = form.querySelector('[data-no-expiration]');
  const expiration = form.elements.policy_expiration_date;
  if (!noExpiration || !expiration) {
    return;
  }

  expiration.disabled = noExpiration.checked;
  if (noExpiration.checked) {
    expiration.value = '';
  }
}

function isUploadFormReady(form) {
  const fileInput = form.querySelector('[data-file-input]');
  const hasFile = Boolean(fileInput?.files?.length);
  const version = form.elements.version_label?.value?.trim() || '';
  const effective = form.elements.policy_effective_date?.value || '';
  const expiration = form.elements.policy_expiration_date?.value || '';
  const noExpiration = form.elements.no_expiration?.checked;
  return hasFile && /^V\d+\.\d+$/i.test(version) && effective !== '' && (noExpiration || expiration !== '');
}

function updateUploadButtonState(form) {
  const button = form.querySelector('button[type="submit"]');
  if (!button || form.dataset.busy === '1') {
    return;
  }

  button.disabled = !isUploadFormReady(form);
}

function setUploadBusy(form, busy) {
  form.dataset.busy = busy ? '1' : '0';
  form.querySelectorAll('input, select, button').forEach((element) => {
    element.disabled = busy;
  });
  if (!busy) {
    syncNoExpiration(form);
  }
}

async function refreshFiles() {
  renderFileGroupOptions();
  try {
    const response = await apiRequest('/files');
    files = response.files || [];
    renderFiles();
    if (selectedUserId) {
      await loadSelectedUserPermissions();
    }
  } catch (error) {
    showStatus('files', error.message);
  }
}

async function refreshDashboard() {
  if (currentUser?.globalRole !== 'superuser' && manageableGroups.length === 0) {
    return;
  }

  if (currentUser.globalRole === 'superuser') {
    dashboardGroupUsers = await loadDashboardGroupUsers();
    dashboardActivity = await loadDashboardActivity();
  } else {
    dashboardGroupUsers = [];
    dashboardActivity = [];
  }

  renderDashboard();
}

async function loadDashboardGroupUsers() {
  const results = [];
  for (const group of groups) {
    try {
      const response = await apiRequest(`/groups/${group.id}/users`);
      results.push({ group, users: response.users || [] });
    } catch (error) {
      results.push({ group, users: [] });
    }
  }
  return results;
}

async function loadDashboardActivity() {
  try {
    const response = await apiRequest('/audit');
    return (response.logs || []).slice(0, 8);
  } catch (error) {
    return [];
  }
}

function renderDashboard() {
  const userCount = document.querySelector('[data-dashboard-users]');
  const groupCount = document.querySelector('[data-dashboard-groups]');
  const fileCount = document.querySelector('[data-dashboard-files]');
  if (!userCount || !groupCount || !fileCount) {
    return;
  }

  const visibleGroups = currentUser.globalRole === 'superuser' ? groups : manageableGroups;
  userCount.textContent = currentUser.globalRole === 'superuser' ? users.length : '--';
  groupCount.textContent = visibleGroups.length;
  fileCount.textContent = files.length;

  const currentCount = document.querySelector('[data-dashboard-current]');
  const expiringCount = document.querySelector('[data-dashboard-expiring]');
  const riskCount = document.querySelector('[data-dashboard-risk]');
  if (currentCount) {
    currentCount.textContent = files.filter((file) => ['vigente', 'sin_caducidad'].includes(file.policy_status)).length;
  }
  if (expiringCount) {
    expiringCount.textContent = files.filter((file) => file.policy_status === 'por_vencer').length;
  }
  if (riskCount) {
    riskCount.textContent = files.filter((file) => file.policy_status === 'vencida' || file.status === 'error').length;
  }

  renderDocsByGroup(visibleGroups);
  renderDocsByStatus();
  renderUsersByGroup();
  renderExpiringDocs();
  renderRecentActivity();
}

function renderDocsByGroup(visibleGroups) {
  const container = document.querySelector('[data-docs-by-group]');
  if (!container) {
    return;
  }

  const rows = visibleGroups.map((group) => ({
    label: group.name,
    count: files.filter((file) => Number(file.group_id) === Number(group.id)).length,
  }));
  renderPieChart(container, rows, 'documentos');
}

function renderDocsByStatus() {
  const container = document.querySelector('[data-docs-by-status]');
  if (!container) {
    return;
  }

  const labels = {
    indexed: 'Indexados',
    pending: 'Pendientes',
    processing: 'Procesando',
    error: 'Error',
    deleted: 'Eliminados',
  };
  const rows = Object.entries(labels).map(([status, label]) => ({
    label,
    count: files.filter((file) => file.status === status).length,
  }));
  renderPieChart(container, rows, 'archivos');
}

function renderUsersByGroup() {
  const card = document.querySelector('[data-users-by-group-card]');
  const container = document.querySelector('[data-users-by-group]');
  if (!card || !container) {
    return;
  }

  card.hidden = currentUser.globalRole !== 'superuser';
  if (currentUser.globalRole !== 'superuser') {
    return;
  }

  const rows = dashboardGroupUsers.map((item) => ({
    label: item.group.name,
    count: item.users.length,
    detail: item.users.map((user) => `${user.name} (${user.role})`).join(', '),
  }));
  renderPieChart(container, rows, 'usuarios');
}

function renderExpiringDocs() {
  const container = document.querySelector('[data-expiring-docs]');
  if (!container) {
    return;
  }

  const expiring = files
    .filter((file) => file.policy_expiration_date && ['por_vencer', 'vencida'].includes(file.policy_status))
    .sort((a, b) => String(a.policy_expiration_date).localeCompare(String(b.policy_expiration_date)))
    .slice(0, 8);

  if (!expiring.length) {
    container.innerHTML = '<p class="muted">Sin documentos proximos a vencer.</p>';
    return;
  }

  container.innerHTML = expiring.map((file) => `
    <article class="activity-row">
      <strong>${escapeHtml(file.display_name)}</strong>
      <span>${escapeHtml(file.group_name || '')} · ${escapeHtml(file.policy_status)} · ${escapeHtml(file.policy_expiration_date || '')}</span>
    </article>
  `).join('');
}

function renderRecentActivity() {
  const card = document.querySelector('[data-recent-activity-card]');
  const container = document.querySelector('[data-recent-activity]');
  if (!card || !container) {
    return;
  }

  card.hidden = currentUser.globalRole !== 'superuser';
  if (currentUser.globalRole !== 'superuser') {
    return;
  }

  if (!dashboardActivity.length) {
    container.innerHTML = '<p class="muted">Sin actividad reciente.</p>';
    return;
  }

  container.innerHTML = dashboardActivity.map((log) => `
    <article class="activity-row">
      <strong>${escapeHtml(actionLabel(log.action))}</strong>
      <span>${escapeHtml(log.user_name || `Usuario ${log.user_id || ''}`)} · ${escapeHtml(log.entity_type || '')} ${escapeHtml(log.entity_id || '')} · ${formatDateTime(log.created_at)}</span>
    </article>
  `).join('');
}

function renderBarList(container, rows, unit) {
  container.innerHTML = '';
  if (!rows.length) {
    container.innerHTML = '<p class="muted">Sin datos para mostrar.</p>';
    return;
  }

  const max = Math.max(1, ...rows.map((row) => row.count));
  rows.forEach((row) => {
    const item = document.createElement('article');
    item.className = 'bar-row';
    const width = Math.max(6, Math.round((row.count / max) * 100));
    item.innerHTML = `
      <div class="bar-row-head">
        <strong>${escapeHtml(row.label)}</strong>
        <span>${row.count} ${unit}</span>
      </div>
      <div class="bar-track"><span style="width: ${width}%"></span></div>
      ${row.detail ? `<p class="muted small">${escapeHtml(row.detail)}</p>` : ''}
    `;
    container.appendChild(item);
  });
}

function renderPieChart(container, rows, unit) {
  container.innerHTML = '';
  const visibleRows = rows.filter((row) => row.count > 0);
  if (!visibleRows.length) {
    container.innerHTML = '<p class="muted">Sin datos para mostrar.</p>';
    return;
  }

  const colors = ['#031D47', '#345682', '#132738', '#CB1B30', '#7c98b8', '#B3BFC6', '#5b6f91'];
  const total = visibleRows.reduce((sum, row) => sum + row.count, 0);
  let start = 0;
  const segments = visibleRows.map((row, index) => {
    const degrees = (row.count / total) * 360;
    const end = start + degrees;
    const segment = `${colors[index % colors.length]} ${start.toFixed(2)}deg ${end.toFixed(2)}deg`;
    start = end;
    return segment;
  });

  const wrapper = document.createElement('div');
  wrapper.className = 'pie-chart-card';
  wrapper.innerHTML = `
    <div class="pie-chart" style="--pie-data: ${segments.join(', ')}">
      <span>${total}<small>${escapeHtml(unit)}</small></span>
    </div>
    <div class="pie-legend">
      ${visibleRows.map((row, index) => {
        const percent = Math.round((row.count / total) * 100);
        return `
          <article class="pie-legend-row">
            <i style="background: ${colors[index % colors.length]}"></i>
            <span>
              <strong>${escapeHtml(row.label)}</strong>
              <small>${row.count} ${escapeHtml(unit)} · ${percent}%${row.detail ? ` · ${escapeHtml(row.detail)}` : ''}</small>
            </span>
          </article>
        `;
      }).join('')}
    </div>
  `;
  container.appendChild(wrapper);
}

function actionLabel(action) {
  const labels = {
    login: 'Inicio de sesion',
    logout: 'Cierre de sesion',
    chat_message: 'Consulta en chat',
    upload_file: 'Carga de archivo',
    update_file: 'Edicion de archivo',
    replace_file: 'Reemplazo de archivo',
    delete_file: 'Eliminacion de archivo',
    update_file_policy: 'Actualizacion de vigencia',
    create_user: 'Alta de usuario',
    update_user: 'Edicion de usuario',
    delete_user: 'Eliminacion de usuario',
    create_group: 'Alta de grupo',
    update_group: 'Edicion de grupo',
    delete_group: 'Eliminacion de grupo',
    update_user_permissions: 'Permisos de consulta',
  };
  return labels[action] || action || 'Actividad';
}

function renderFileGroupOptions() {
  const select = document.querySelector('[data-file-form] select[name="group_id"]');
  if (!select) {
    return;
  }
  const source = currentUser.globalRole === 'superuser' ? groups : manageableGroups;
  select.innerHTML = source
    .filter((group) => group.active !== false)
    .map((group) => `<option value="${group.id}">${escapeHtml(group.name)}</option>`)
    .join('');

  if (currentUser.globalRole !== 'superuser' && source.length > 0) {
    select.value = source[0].id;
  }
}

function renderFiles() {
  const tbody = document.querySelector('[data-files-table]');
  if (!tbody) {
    return;
  }
  tbody.innerHTML = '';
  const filteredFiles = filterByName(files, 'files');
  if (!filteredFiles.length) {
    tbody.innerHTML = '<tr><td colspan="9" class="muted">Sin archivos que coincidan con el filtro.</td></tr>';
    return;
  }
  filteredFiles.forEach((file) => {
    const row = document.createElement('tr');
    const expiration = file.policy_expiration_date || 'Sin caducidad';
    row.innerHTML = `
      <td>${escapeHtml(file.display_name)}<br><span class="muted">${escapeHtml(file.original_name)}</span></td>
      <td>${escapeHtml(file.group_name || '')}</td>
      <td>${escapeHtml(file.status)} / ${escapeHtml(file.policy_status)}${file.processing_error ? `<br><span class="error">${escapeHtml(file.processing_error)}</span>` : ''}</td>
      <td>${escapeHtml(expiration)}</td>
      <td>${escapeHtml(file.version_label || `V${file.version_number || 1}.0`)}</td>
      <td>${escapeHtml(file.created_by_name || file.policy_owner || '')}</td>
      <td>${formatDateTime(file.created_at)}</td>
      <td>${formatDateTime(file.updated_at)}</td>
      <td class="row-actions">
        <button type="button" data-action="preview">Ver</button>
        <button type="button" data-action="process">Reprocesar</button>
        <button type="button" data-action="chunks">Chunks</button>
        <button type="button" data-action="versions">Versiones</button>
        <button type="button" data-action="replace">Reemplazar</button>
        <button type="button" data-action="delete" class="danger-button">Eliminar</button>
      </td>
    `;

    row.querySelector('[data-action="preview"]').addEventListener('click', () => {
      previewFile(file);
    });
    row.querySelector('[data-action="process"]').addEventListener('click', () => processFile(file));
    row.querySelector('[data-action="chunks"]').addEventListener('click', () => showChunks(file));
    row.querySelector('[data-action="versions"]').addEventListener('click', () => showVersions(file));
    row.querySelector('[data-action="replace"]').addEventListener('click', () => replaceFile(file));
    row.querySelector('[data-action="delete"]').addEventListener('click', () => deleteFile(file));
    tbody.appendChild(row);
  });
  labelResponsiveTables(tbody.closest('table'));
}

async function processFile(file) {
  const confirmed = await showConfirm('Reprocesar archivo', `Volver a procesar ${file.display_name} y regenerar sus chunks?`);
  if (!confirmed) {
    return;
  }

  try {
    await apiRequest(`/files/${file.id}/process`, { method: 'POST' });
    showStatus('files', 'Archivo reprocesado correctamente.');
    await refreshFiles();
  } catch (error) {
    showStatus('files', error.message);
    await refreshFiles();
  }
}

async function showChunks(file) {
  try {
    const response = await apiRequest(`/files/${file.id}/chunks`);
    const panel = document.querySelector('[data-chunks-panel]');
    const list = document.querySelector('[data-chunks-list]');
    list.innerHTML = '';

    if (!response.chunks.length) {
      list.innerHTML = '<p class="muted">Este archivo aun no tiene chunks. Se generan automaticamente al subir o reemplazar el archivo.</p>';
    } else {
      response.chunks.forEach((chunk) => {
        const item = document.createElement('div');
        item.className = 'chunk-item';
        item.innerHTML = `<strong>Chunk ${chunk.chunk_index + 1}${chunk.page_number ? ` · pagina ${chunk.page_number}` : ''}</strong><p>${escapeHtml(chunk.content)}</p>`;
        list.appendChild(item);
      });
    }

    panel.hidden = false;
  } catch (error) {
    showStatus('files', error.message);
  }
}

async function previewFile(file) {
  try {
    await openReferencePreview({
      fileId: file.id,
      fileName: file.display_name || file.original_name || 'Archivo',
      versionNumber: file.version_number || 1,
      pageNumber: 1,
      policyStatus: file.policy_status || '',
      policyExpirationDate: file.policy_expiration_date || null,
    });
  } catch (error) {
    showStatus('files', error.message);
  }
}

function bindPreviewUi() {
  document.querySelector('[data-preview-zoom-in]')?.addEventListener('click', () => {
    previewState.zoom = Math.min(2.5, previewState.zoom + 0.15);
    renderPreview();
  });
  document.querySelector('[data-preview-zoom-out]')?.addEventListener('click', () => {
    previewState.zoom = Math.max(0.5, previewState.zoom - 0.15);
    renderPreview();
  });
  document.querySelector('[data-preview-zoom-reset]')?.addEventListener('click', () => {
    previewState.zoom = 1;
    renderPreview();
  });
  document.querySelector('[data-preview-prev]')?.addEventListener('click', () => {
    previewState.page = Math.max(1, previewState.page - 1);
    renderPreview();
  });
  document.querySelector('[data-preview-next]')?.addEventListener('click', () => {
    previewState.page = previewState.totalPages ? Math.min(previewState.totalPages, previewState.page + 1) : previewState.page + 1;
    renderPreview();
  });
}

async function openReferencePreview(reference) {
  const blob = await apiBlob(`/files/${reference.fileId}/preview`);
  if (previewState.url) {
    URL.revokeObjectURL(previewState.url);
  }

  previewState = {
    url: URL.createObjectURL(blob),
    mime: blob.type || '',
    title: reference.fileName || 'Archivo',
    page: Number(reference.pageNumber || 1),
    totalPages: null,
    zoom: 1,
    reference,
    pdfDoc: null,
  };

  if (isPreviewPdf()) {
    await loadPdfDocument();
  }
  await renderPreview();

  const chatButton = document.querySelector('[data-view-target="chat"]');
  if (chatButton && !chatButton.classList.contains('active')) {
    chatButton.click();
  }
}

async function loadPdfDocument() {
  if (!window.pdfjsLib || !window.pdfjsLib.getDocument) {
    return;
  }

  try {
    window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    previewState.pdfDoc = await window.pdfjsLib.getDocument(previewState.url).promise;
    previewState.totalPages = previewState.pdfDoc.numPages;
    previewState.page = Math.min(Math.max(1, previewState.page), previewState.totalPages);
  } catch (error) {
    previewState.pdfDoc = null;
    previewState.totalPages = null;
  }
}

async function renderPreview() {
  const stage = document.querySelector('[data-preview-stage]');
  const title = document.querySelector('[data-preview-title]');
  const meta = document.querySelector('[data-preview-meta]');
  const page = document.querySelector('[data-preview-page]');
  if (!stage || !title || !meta || !page) {
    return;
  }

  if (!previewState.url) {
    return;
  }

  const ref = previewState.reference || {};
  title.textContent = previewState.title;
  page.textContent = `Pagina ${previewState.page || '-'}${previewState.totalPages ? ` de ${previewState.totalPages}` : ''}`;
  meta.textContent = [
    `Version ${ref.versionNumber || '-'}`,
    ref.policyStatus ? `Caducidad: ${ref.policyStatus}` : '',
    ref.policyExpirationDate ? `vence ${ref.policyExpirationDate}` : '',
  ].filter(Boolean).join(' · ');

  stage.innerHTML = '';
  if (isPreviewPdf()) {
    if (previewState.pdfDoc) {
      const pdfPage = await previewState.pdfDoc.getPage(previewState.page);
      const viewport = pdfPage.getViewport({ scale: previewState.zoom });
      const canvas = document.createElement('canvas');
      const context = canvas.getContext('2d');
      canvas.className = 'preview-canvas';
      canvas.width = viewport.width;
      canvas.height = viewport.height;
      stage.appendChild(canvas);
      await pdfPage.render({ canvasContext: context, viewport }).promise;
      return;
    }

    const iframe = document.createElement('iframe');
    iframe.className = 'preview-frame';
    iframe.src = `${previewState.url}#page=${previewState.page}&zoom=${Math.round(previewState.zoom * 100)}`;
    iframe.style.transform = `scale(${previewState.zoom})`;
    iframe.style.transformOrigin = 'top left';
    iframe.style.width = `${100 / previewState.zoom}%`;
    iframe.style.height = `${720 / previewState.zoom}px`;
    stage.appendChild(iframe);
    return;
  }

  const image = document.createElement('img');
  image.className = 'preview-image';
  image.src = previewState.url;
  image.alt = previewState.title;
  image.style.transform = `scale(${previewState.zoom})`;
  image.style.transformOrigin = 'top center';
  stage.appendChild(image);
}

function isPreviewPdf() {
  return previewState.mime.includes('pdf') || previewState.title.toLowerCase().endsWith('.pdf');
}

async function showVersions(file) {
  try {
    const response = await apiRequest(`/files/${file.id}/versions`);
    const summary = response.versions
      .map((version) => `${version.version_label || `V${version.version_number}.0`}${version.is_active ? ' activa' : ''}: ${version.original_name}`)
      .join('\n');
    alert(summary || 'Sin versiones.');
  } catch (error) {
    showStatus('files', error.message);
  }
}

async function replaceFile(file) {
  const confirmed = await showConfirm('Reemplazar archivo', `Crear una nueva version para ${file.display_name}?`);
  if (!confirmed) {
    return;
  }

  const versionLabel = window.prompt('Indica la nueva version en formato Vx.x', nextVersionLabel(file.version_label || file.version_number));
  if (!versionLabel) {
    return;
  }
  if (!/^V\d+\.\d+$/i.test(versionLabel.trim())) {
    showStatus('files', 'La version debe tener formato Vx.x, por ejemplo V2.0.');
    return;
  }

  const input = document.createElement('input');
  input.type = 'file';
  input.accept = '.pdf,.png,.jpg,.jpeg,.webp';
  input.addEventListener('change', async () => {
    if (!input.files.length) {
      return;
    }
    const formData = new FormData();
    formData.append('file', input.files[0]);
    formData.append('version_label', versionLabel.trim().toUpperCase());
    formData.append('policy_effective_date', file.policy_effective_date || todayIsoDate());
    if (file.policy_expiration_date) {
      formData.append('policy_expiration_date', file.policy_expiration_date);
    } else {
      formData.append('no_expiration', '1');
    }
    formData.append('change_notes', 'Reemplazo desde interfaz');
    try {
      const response = await apiRequest(`/files/${file.id}/replace`, { method: 'POST', body: formData });
      showStatus('files', fileProcessingStatus(response, 'Archivo reemplazado con nueva version.'));
      await refreshFiles();
    } catch (error) {
      showStatus('files', error.message);
    }
  });
  input.click();
}

function nextVersionLabel(current) {
  const value = String(current || 'V1.0').toUpperCase();
  const match = value.match(/^V(\d+)\.(\d+)$/);
  if (!match) {
    return 'V2.0';
  }
  return `V${Number(match[1]) + 1}.0`;
}

function todayIsoDate() {
  return new Date().toISOString().slice(0, 10);
}

function fileProcessingStatus(response, successMessage) {
  if (!response || response.processed === undefined) {
    return successMessage;
  }

  if (response.processed) {
    return `${successMessage} Procesado y con chunks generados.`;
  }

  return `${successMessage} Quedo pendiente de procesar: ${response.processingError || 'revisa la configuracion de procesamiento.'}`;
}

async function deleteFile(file) {
  const confirmed = await showConfirm('Eliminar archivo', `Eliminar archivo ${file.display_name}?`);
  if (!confirmed) {
    return;
  }
  try {
    await apiRequest(`/files/${file.id}`, { method: 'DELETE' });
    showStatus('files', 'Archivo eliminado.');
    await refreshFiles();
  } catch (error) {
    showStatus('files', error.message);
  }
}

function renderUsers() {
  const tbody = document.querySelector('[data-users-table]');
  tbody.innerHTML = '';
  const filteredUsers = filterByName(users, 'users');
  if (!filteredUsers.length) {
    tbody.innerHTML = '<tr><td colspan="8" class="muted">Sin usuarios que coincidan con el filtro.</td></tr>';
    return;
  }
  filteredUsers.forEach((user) => {
    const row = document.createElement('tr');
    row.innerHTML = `
      <td>${escapeHtml(user.name)}</td>
      <td>${escapeHtml(user.email)}</td>
      <td>${user.globalRole === 'superuser' ? 'Super usuario' : 'Sin rol global'}</td>
      <td>${user.active ? 'Activo' : 'Inactivo'}</td>
      <td>${escapeHtml(user.createdByName || '')}</td>
      <td>${formatDateTime(user.createdAt)}</td>
      <td>${formatDateTime(user.updatedAt)}</td>
      <td class="row-actions">
        <button type="button" data-action="edit">Editar</button>
        <button type="button" data-action="groups">Grupos</button>
        <button type="button" data-action="delete" class="danger-button">Eliminar</button>
      </td>
    `;

    row.querySelector('[data-action="edit"]').addEventListener('click', () => editUser(user));
    row.querySelector('[data-action="groups"]').addEventListener('click', () => selectUser(user));
    row.querySelector('[data-action="delete"]').addEventListener('click', () => deleteUser(user));
    tbody.appendChild(row);
  });
  labelResponsiveTables(tbody.closest('table'));
}

function renderGroups() {
  const tbody = document.querySelector('[data-groups-table]');
  tbody.innerHTML = '';
  const filteredGroups = filterByName(groups, 'groups');
  if (!filteredGroups.length) {
    tbody.innerHTML = '<tr><td colspan="7" class="muted">Sin grupos que coincidan con el filtro.</td></tr>';
    return;
  }
  filteredGroups.forEach((group) => {
    const row = document.createElement('tr');
    row.innerHTML = `
      <td>${escapeHtml(group.name)}</td>
      <td>${escapeHtml(group.description || '')}</td>
      <td>${group.active ? 'Activo' : 'Inactivo'}</td>
      <td>${escapeHtml(group.created_by_name || group.createdByName || '')}</td>
      <td>${formatDateTime(group.created_at || group.createdAt)}</td>
      <td>${formatDateTime(group.updated_at || group.updatedAt)}</td>
      <td class="row-actions">
        <button type="button" data-action="edit">Editar</button>
        <button type="button" data-action="delete" class="danger-button">Eliminar</button>
      </td>
    `;

    row.querySelector('[data-action="edit"]').addEventListener('click', () => editGroup(group));
    row.querySelector('[data-action="delete"]').addEventListener('click', () => deleteGroup(group));
    tbody.appendChild(row);
  });
  labelResponsiveTables(tbody.closest('table'));
}

function filterByName(items, target) {
  const query = normalizeSearch(document.querySelector(`[data-filter="${target}"]`)?.value || '');
  if (!query) {
    return items;
  }

  return items.filter((item) => normalizeSearch(searchTextFor(target, item)).includes(query));
}

function searchTextFor(target, item) {
  if (target === 'users') {
    return `${item.name || ''} ${item.email || ''}`;
  }
  if (target === 'groups') {
    return `${item.name || ''} ${item.description || ''}`;
  }
  if (target === 'files') {
    return `${item.display_name || ''} ${item.original_name || ''}`;
  }
  if (target === 'audit') {
    return `${item.user_name || ''} Usuario ${item.user_id || ''}`;
  }
  return '';
}

function normalizeSearch(value) {
  return String(value)
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .trim();
}

function renderMembershipGroupOptions() {
  const select = document.querySelector('[data-membership-form] select[name="groupId"]');
  select.innerHTML = groups
    .filter((group) => group.active)
    .map((group) => `<option value="${group.id}">${escapeHtml(group.name)}</option>`)
    .join('');
}

function editUser(user) {
  const form = document.querySelector('[data-user-form]');
  form.elements.id.value = user.id;
  form.elements.name.value = user.name;
  form.elements.email.value = user.email;
  form.elements.password.value = '';
  form.elements.globalRole.value = user.globalRole;
  form.elements.active.checked = user.active;
}

function resetUserForm() {
  const form = document.querySelector('[data-user-form]');
  form.reset();
  form.elements.id.value = '';
  form.elements.active.checked = true;
}

async function deleteUser(user) {
  if (user.id === currentUser.id) {
    showStatus('users', 'No puedes eliminar tu propio usuario.');
    return;
  }

  const confirmed = await showConfirm('Eliminar usuario', `Eliminar usuario ${user.email}?`);
  if (!confirmed) {
    return;
  }

  try {
    await apiRequest(`/users/${user.id}`, { method: 'DELETE' });
    showStatus('users', 'Usuario eliminado.');
    await refreshPhase2Data();
  } catch (error) {
    showStatus('users', error.message);
  }
}

async function selectUser(user) {
  selectedUserId = user.id;
  document.querySelector('[data-selected-user]').textContent = `Usuario seleccionado: ${user.name} (${user.email})`;
  await loadSelectedUserGroups();
  await loadSelectedUserPermissions();
}

async function loadSelectedUserGroups() {
  const tbody = document.querySelector('[data-user-groups-table]');
  tbody.innerHTML = '';
  selectedUserGroups = [];
  if (!selectedUserId) {
    renderSelectedUserGroupPermissions();
    return;
  }

  const response = await apiRequest(`/users/${selectedUserId}/groups`);
  selectedUserGroups = response.groups || [];
  selectedUserGroups.forEach((group) => {
    const row = document.createElement('tr');
    row.innerHTML = `
      <td>${escapeHtml(group.name)}</td>
      <td>
        <select>
          <option value="basic"${group.role === 'basic' ? ' selected' : ''}>Basico</option>
          <option value="admin"${group.role === 'admin' ? ' selected' : ''}>Administrador</option>
        </select>
      </td>
      <td class="row-actions">
        <button type="button" data-action="save">Guardar</button>
        <button type="button" data-action="remove" class="danger-button">Quitar</button>
      </td>
    `;

    row.querySelector('[data-action="save"]').addEventListener('click', async () => {
      const role = row.querySelector('select').value;
      await apiRequest(`/users/${selectedUserId}/groups/${group.id}`, {
        method: 'PUT',
        body: JSON.stringify({ role }),
      });
      showStatus('users', 'Rol de grupo actualizado.');
      await loadSelectedUserGroups();
      await loadSelectedUserPermissions();
    });

    row.querySelector('[data-action="remove"]').addEventListener('click', async () => {
      const confirmed = await showConfirm('Quitar grupo', `Quitar ${group.name} de este usuario?`);
      if (!confirmed) {
        return;
      }
      await apiRequest(`/users/${selectedUserId}/groups/${group.id}`, { method: 'DELETE' });
      showStatus('users', 'Grupo removido del usuario.');
      await loadSelectedUserGroups();
      await loadSelectedUserPermissions();
    });

    tbody.appendChild(row);
  });
  labelResponsiveTables(tbody.closest('table'));
  renderSelectedUserGroupPermissions();
}

async function loadSelectedUserPermissions() {
  renderSelectedUserGroupPermissions();
  const filesContainer = document.querySelector('[data-user-file-permissions]');
  if (!filesContainer) {
    return;
  }

  filesContainer.innerHTML = '';
  if (!selectedUserId) {
    filesContainer.innerHTML = '<p class="muted">Selecciona un usuario.</p>';
    return;
  }

  try {
    const response = await apiRequest(`/users/${selectedUserId}/permissions`);
    selectedUserFilePermissions = new Set((response.fileIds || []).map(Number));
    renderSelectedUserFilePermissions();
  } catch (error) {
    showStatus('users', error.message);
  }
}

function renderSelectedUserGroupPermissions() {
  const container = document.querySelector('[data-user-group-permissions]');
  if (!container) {
    return;
  }

  if (!selectedUserId) {
    container.innerHTML = '<p class="muted">Selecciona un usuario.</p>';
    return;
  }

  const selectedById = new Map(selectedUserGroups.map((group) => [Number(group.id), group]));
  const activeGroups = groups.filter((group) => group.active !== false);
  container.innerHTML = activeGroups.length
    ? activeGroups.map((group) => {
      const selected = selectedById.get(Number(group.id));
      const role = selected?.role === 'admin' ? 'Administrador' : 'Basico';
      return `
        <label class="check-row permission-check">
          <input type="checkbox" value="${group.id}" ${selected ? 'checked' : ''}>
          <span><strong>${escapeHtml(group.name)}</strong><small>${selected ? role : 'Sin asignar'}</small></span>
        </label>
      `;
    }).join('')
    : '<p class="muted">No hay grupos registrados.</p>';

  container.querySelectorAll('input[type="checkbox"]').forEach((input) => {
    input.addEventListener('change', () => {
      syncVisibleFilePermissionSelection();
      renderSelectedUserFilePermissions();
    });
  });
}

function renderSelectedUserFilePermissions() {
  const container = document.querySelector('[data-user-file-permissions]');
  if (!container) {
    return;
  }

  if (!selectedUserId) {
    container.innerHTML = '<p class="muted">Selecciona un usuario.</p>';
    return;
  }

  const selectedGroupIds = new Set(selectedPermissionGroupIds());
  if (selectedGroupIds.size === 0) {
    container.innerHTML = '<p class="muted">Selecciona uno o mas grupos para mostrar sus archivos.</p>';
    return;
  }

  const visibleFiles = files.filter((file) => selectedGroupIds.has(Number(file.group_id)));
  container.innerHTML = visibleFiles.length
    ? visibleFiles.map((file) => `
        <label class="check-row">
          <input type="checkbox" value="${file.id}" ${selectedUserFilePermissions.has(Number(file.id)) ? 'checked' : ''}>
          ${escapeHtml(file.group_name || '')} / ${escapeHtml(file.display_name)}
        </label>
      `).join('')
    : '<p class="muted">No hay archivos disponibles en los grupos seleccionados.</p>';
}

function syncVisibleFilePermissionSelection() {
  document.querySelectorAll('[data-user-file-permissions] input[type="checkbox"]').forEach((input) => {
    const fileId = Number(input.value);
    if (input.checked) {
      selectedUserFilePermissions.add(fileId);
    } else {
      selectedUserFilePermissions.delete(fileId);
    }
  });
}

async function refreshSelectedUserAfterPermissionSave() {
  await loadSelectedUserGroups();
  await loadSelectedUserPermissions();
}

function selectedPermissionGroupIds() {
  return Array.from(document.querySelectorAll('[data-user-group-permissions] input:checked'))
    .map((input) => Number(input.value));
}

function selectedPermissionFileIds() {
  syncVisibleFilePermissionSelection();
  const selectedGroupIds = new Set(selectedPermissionGroupIds());
  return Array.from(selectedUserFilePermissions).filter((fileId) => {
    const file = files.find((item) => Number(item.id) === Number(fileId));
    return file && selectedGroupIds.has(Number(file.group_id));
  });
}

async function saveSelectedUserPermissions() {
  if (!selectedUserId) {
    showStatus('users', 'Selecciona un usuario para guardar permisos.');
    return;
  }

  const groupIds = selectedPermissionGroupIds();
  const fileIds = selectedPermissionFileIds();

  try {
    await apiRequest(`/users/${selectedUserId}/permissions`, {
      method: 'PUT',
      body: JSON.stringify({ groupIds, fileIds }),
    });
    showStatus('users', 'Permisos de consulta actualizados.');
    await refreshSelectedUserAfterPermissionSave();
  } catch (error) {
    showStatus('users', error.message);
  }
}

function labelResponsiveTables(scope = document) {
  const tables = scope instanceof HTMLTableElement ? [scope] : Array.from(scope.querySelectorAll('table'));
  tables.forEach((table) => {
    const headers = Array.from(table.querySelectorAll('thead th')).map((header) => header.textContent.trim());
    table.querySelectorAll('tbody tr').forEach((row) => {
      Array.from(row.children).forEach((cell, index) => {
        const label = headers[index] || 'Acciones';
        cell.dataset.label = label || 'Acciones';
      });
    });
  });
}

function editGroup(group) {
  const form = document.querySelector('[data-group-form]');
  form.elements.id.value = group.id;
  form.elements.name.value = group.name;
  form.elements.description.value = group.description || '';
  form.elements.active.checked = group.active;
}

function resetGroupForm() {
  const form = document.querySelector('[data-group-form]');
  form.reset();
  form.elements.id.value = '';
  form.elements.active.checked = true;
}

async function deleteGroup(group) {
  const confirmed = await showConfirm('Eliminar grupo', `Eliminar grupo ${group.name}?`);
  if (!confirmed) {
    return;
  }

  try {
    await apiRequest(`/groups/${group.id}`, { method: 'DELETE' });
    showStatus('groups', 'Grupo eliminado.');
    await refreshPhase2Data();
  } catch (error) {
    showStatus('groups', error.message);
  }
}

function showStatus(area, message) {
  const element = document.querySelector(`[data-${area}-status]`);
  if (element) {
    element.textContent = message;
  }
  if (message) {
    showMessage('SmartRAG Chat', message);
  }
}

function showMessage(title, message) {
  const modal = document.querySelector('[data-modal]');
  if (!modal) {
    alert(message);
    return Promise.resolve();
  }

  modal.querySelector('[data-modal-title]').textContent = title;
  modal.querySelector('[data-modal-message]').textContent = message;
  modal.hidden = false;

  return new Promise((resolve) => {
    const confirmButton = modal.querySelector('[data-modal-confirm]');
    const cancelButton = modal.querySelector('[data-modal-cancel]');

    confirmButton.textContent = 'Aceptar';
    cancelButton.hidden = true;

    const onConfirm = () => {
      modal.hidden = true;
      cancelButton.hidden = false;
      confirmButton.textContent = 'Confirmar';
      confirmButton.removeEventListener('click', onConfirm);
      resolve();
    };

    confirmButton.addEventListener('click', onConfirm);
  });
}

function showConfirm(title, message) {
  const modal = document.querySelector('[data-modal]');
  if (!modal) {
    return Promise.resolve(window.confirm(message));
  }

  modal.querySelector('[data-modal-title]').textContent = title;
  modal.querySelector('[data-modal-message]').textContent = message;
  modal.hidden = false;

  return new Promise((resolve) => {
    const confirmButton = modal.querySelector('[data-modal-confirm]');
    const cancelButton = modal.querySelector('[data-modal-cancel]');
    confirmButton.textContent = 'Confirmar';
    cancelButton.hidden = false;

    const cleanup = (value) => {
      modal.hidden = true;
      confirmButton.removeEventListener('click', onConfirm);
      cancelButton.removeEventListener('click', onCancel);
      resolve(value);
    };

    const onConfirm = () => cleanup(true);
    const onCancel = () => cleanup(false);

    confirmButton.addEventListener('click', onConfirm);
    cancelButton.addEventListener('click', onCancel);
  });
}

function escapeHtml(value) {
  return String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}

function formatDateTime(value) {
  if (!value) {
    return '';
  }
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) {
    return String(value);
  }
  return date.toLocaleString('es-MX', {
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  });
}
