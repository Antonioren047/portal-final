function requireToken() {
  if (!localStorage.getItem('smartRagToken')) {
    window.location.href = 'login.html';
  }
}

function logout() {
  apiRequest('/auth/logout', { method: 'POST' }).finally(() => {
    localStorage.removeItem('smartRagToken');
    window.location.href = 'login.html';
  });
}

async function loadCurrentUser() {
  try {
    return await apiRequest('/auth/me');
  } catch (error) {
    localStorage.removeItem('smartRagToken');
    window.location.href = 'login.html';
    return null;
  }
}
