function resolveApiBase() {
  if (window.location.protocol === 'file:') {
    return 'http://localhost/smart-rag-chat/backend/public/api';
  }

  const frontendMarker = '/frontend/';
  const markerIndex = window.location.pathname.indexOf(frontendMarker);
  if (markerIndex >= 0) {
    const projectRoot = window.location.pathname.slice(0, markerIndex);
    return `${projectRoot}/backend/public/api`;
  }

  return '/api';
}

const API_BASE = resolveApiBase();

async function apiRequest(path, options = {}) {
  showLoading();
  const token = localStorage.getItem('smartRagToken');
  const isFormData = options.body instanceof FormData;
  const headers = {
    ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
    ...(options.headers || {}),
  };

  if (token) {
    headers.Authorization = `Bearer ${token}`;
  }

  let response;
  let data;
  try {
    response = await fetch(`${API_BASE}${path}`, {
      ...options,
      headers,
    });
    data = await response.json().catch(() => ({}));
  } finally {
    hideLoading();
  }

  if (!response.ok) {
    throw new Error(data.error || 'Error de API');
  }

  return data;
}

async function apiBlob(path) {
  showLoading();
  const token = localStorage.getItem('smartRagToken');
  let response;
  try {
    response = await fetch(`${API_BASE}${path}`, {
      headers: token ? { Authorization: `Bearer ${token}` } : {},
    });
  } finally {
    hideLoading();
  }

  if (!response.ok) {
    throw new Error('No se pudo abrir el archivo');
  }

  return response.blob();
}

function showLoading() {
  const overlay = document.querySelector('[data-loading]');
  if (overlay) {
    overlay.hidden = false;
  }
}

function hideLoading() {
  const overlay = document.querySelector('[data-loading]');
  if (overlay) {
    overlay.hidden = true;
  }
}
