// Admin Dashboard Script
document.addEventListener("DOMContentLoaded", initDashboard);

// Handler URLs
const USER_HANDLER_URL = "user_handler.php";
const ACADEMIC_HANDLER_URL = "academic_handler.php";
const FINANCE_HANDLER_URL = "finance_handler.php";
const GENERAL_HANDLER_URL = "general_handler.php";
const APPROVAL_HANDLER_URL = "approval_handler.php";

const MESSAGE_AREA = document.getElementById("admin-message");

// --- Initialization ---
function initDashboard() {
  console.log("Admin Dashboard initializing...");

  setupNavigation();
  // Restore previously active panel (so refresh keeps the same view and loads its data)
  try {
    const savedPanel = localStorage.getItem('adminActivePanel');
    if (savedPanel) {
      const savedNav = document.querySelector(`.nav-item[data-target="${savedPanel}"]`);
      const contentPanels = document.querySelectorAll('.content-panel');
      if (savedNav) {
        // Activate saved nav + panel
        document.querySelectorAll('.nav-item').forEach((i) => i.classList.remove('active'));
        contentPanels.forEach((p) => p.classList.remove('active'));
        savedNav.classList.add('active');
        document.getElementById(savedPanel)?.classList.add('active');

        // Trigger loading for the restored panel
        if (savedPanel === 'exams-results') { loadPendingResults(); loadApprovedResults(); }
        if (savedPanel === 'attendance-management') { const dateInput = document.getElementById("attendance-date-filter"); if (dateInput && !dateInput.value) dateInput.value = new Date().toISOString().split('T')[0]; loadPendingAttendance(); }
        if (savedPanel === 'user-management') fetchAndRenderAllUsers();
        if (savedPanel === 'academic-management') { populateClassDropdowns(); fetchExistingClasses(); fetchExistingSubjects(); loadTeachersForAssignment(); loadSubjectsForAssignment(); loadTeacherAssignments(); loadAllStudents(); }
        if (savedPanel === 'timetable-management') { loadTimetableDropdowns(); loadTimetableForClass(); }
        if (savedPanel === 'messages') loadParentMessages();
        if (savedPanel === 'profile') loadAdminProfile();
      }
    }
  } catch (e) { console.warn('Could not restore saved panel:', e); }
  loadDashboardStats();
  fetchAndRenderPendingUsers();
  fetchFinancialOverview();

  // Form handlers
  document.getElementById("add-user-form")?.addEventListener("submit", handleAddUser);
  document.getElementById("edit-user-form")?.addEventListener("submit", handleEditUser);
  document.getElementById("add-class-form")?.addEventListener("submit", handleAddClass);
  document.getElementById("add-subject-form")?.addEventListener("submit", handleAddSubject);
  document.getElementById("assign-teacher-form")?.addEventListener("submit", handleAssignTeacher);
  document.getElementById("assign-student-form")?.addEventListener("submit", handleAssignStudent);
  document.getElementById("notice-form")?.addEventListener("submit", publishNotice);
  document.getElementById("add-timetable-form")?.addEventListener("submit", handleAddTimetable);
  document.getElementById("settings-form")?.addEventListener("submit", handleSaveSettings);
  document.getElementById("manage-fee-form")?.addEventListener("submit", handleSetFee);
  document.getElementById("admin-message-form")?.addEventListener("submit", handleAdminMessage);
  document.getElementById("profile-form")?.addEventListener("submit", handleProfileSave);

  // Load data on panel switch
  document.querySelector('[data-target="academic-management"]')?.addEventListener("click", () => {
    populateClassDropdowns();
    fetchExistingClasses();
    fetchExistingSubjects();
    loadTeachersForAssignment();
    loadSubjectsForAssignment();
    loadTeacherAssignments();
    loadAllStudents();
  });

  document.querySelector('[data-target="timetable-management"]')?.addEventListener("click", () => {
    loadTimetableDropdowns();
    loadTimetableForClass();
  });

  document.querySelector('[data-target="messages"]')?.addEventListener("click", () => {
    loadParentMessages();
  });

  document.querySelector('[data-target="profile"]')?.addEventListener("click", () => {
    loadAdminProfile();
  });

  document.querySelector('[data-target="attendance-management"]')?.addEventListener("click", () => {
    const dateInput = document.getElementById("attendance-date-filter");
    if (dateInput && !dateInput.value) {
      dateInput.value = new Date().toISOString().split('T')[0];
    }
    loadPendingAttendance();
  });

  document.querySelector('[data-target="user-management"]')?.addEventListener("click", () => {
    fetchAndRenderAllUsers();
  });
  
  document.querySelector('[data-target="exams-results"]')?.addEventListener("click", () => {
    loadPendingResults();
    loadApprovedResults();
  });

  document.querySelector('[data-target="notice-board"]')?.addEventListener("click", () => {
    loadAllNotices();
    populateClassDropdowns(); // For notice class selection
  }, { once: true });

  document.querySelector('[data-target="system-settings"]')?.addEventListener("click", () => {
    loadSystemSettings();
  }, { once: true });

  document.querySelector('[data-target="financial-management"]')?.addEventListener("click", () => {
    loadPendingPayments();
    fetchFinancialOverview();
  }, { once: true });

  fetchAndRenderAllUsers();
  console.log("Dashboard ready.");
}

// --- Navigation ---
function setupNavigation() {
  const navItems = document.querySelectorAll(".nav-item");
  const contentPanels = document.querySelectorAll(".content-panel");

  navItems.forEach((item) => {
    item.addEventListener("click", () => {
      if (item.classList.contains("logout-btn")) return;

      const targetId = item.getAttribute("data-target");
      if (targetId) {
        navItems.forEach((i) => i.classList.remove("active"));
        contentPanels.forEach((p) => p.classList.remove("active"));
        item.classList.add("active");
        document.getElementById(targetId)?.classList.add("active");

        // Persist the last active panel so a page refresh can restore it
        try { localStorage.setItem('adminActivePanel', targetId); } catch (e) { /* ignore */ }

        // Refresh data based on panel
        if (targetId === "user-management") fetchAndRenderAllUsers();
        if (targetId === "financial-management") fetchFinancialOverview();
      }
    });
  });
}

// --- Message Display ---
function displayMessage(message, type) {
  if (!MESSAGE_AREA) return;
  MESSAGE_AREA.innerText = message;
  MESSAGE_AREA.className = `message-area message-${type}`;
  MESSAGE_AREA.style.display = "block";
  MESSAGE_AREA.style.padding = "15px";
  MESSAGE_AREA.style.marginBottom = "15px";
  MESSAGE_AREA.style.borderRadius = "5px";
  MESSAGE_AREA.style.backgroundColor = type === "success" ? "#d4edda" : "#f8d7da";
  MESSAGE_AREA.style.color = type === "success" ? "#155724" : "#721c24";
  setTimeout(() => { MESSAGE_AREA.style.display = "none"; }, 5000);
}

// --- Messages (Parent <> Admin) ---
function loadParentMessages() {
  const tbody = document.getElementById("parent-messages-tbody");
  if (!tbody) return;
  tbody.innerHTML = '<tr><td colspan="4">Loading messages...</td></tr>';

  const formData = new FormData();
  formData.append('action', 'fetch_parent_messages');

  fetch(GENERAL_HANDLER_URL, { method: 'POST', body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.messages) {
        if (data.messages.length === 0) {
          tbody.innerHTML = '<tr><td colspan="4">No messages.</td></tr>';
          return;
        }

        tbody.innerHTML = data.messages.map((m) => {
          const fromName = m.from_username || m.from || 'Parent';
          const subj = (m.subject || '(no subject)').replace(/'/g, "\\'");
          return `
          <tr>
            <td>${fromName}</td>
            <td>${m.subject || '(no subject)'}</td>
            <td>${new Date(m.created_at || m.date).toLocaleString()}</td>
            <td>
              <button class="action-btn edit-btn" onclick="viewParentMessage(${m.id})"><i class="fas fa-eye"></i> View</button>
              <button class="action-btn" onclick="openReplyModal(${m.id}, ${m.sender_id}, '${(fromName || '').replace(/'/g, "\\'")}', '${subj}')"><i class="fas fa-reply"></i> Reply</button>
            </td>
          </tr>
        `}).join('');
      } else {
        tbody.innerHTML = '<tr><td colspan="4">Error loading messages.</td></tr>';
      }
    })
    .catch((e) => {
      console.error('Error fetching parent messages:', e);
      tbody.innerHTML = '<tr><td colspan="4">Error loading messages.</td></tr>';
    });
}

window.viewParentMessage = function(messageId) {
  const formData = new FormData();
  formData.append('action', 'view_parent_message');
  formData.append('message_id', messageId);

  fetch(GENERAL_HANDLER_URL, { method: 'POST', body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.message) {
        // Show content in admin message area/modal (use correct fields)
        const from = data.message.from_username || data.message.from || data.message.sender_name || 'Parent';
        const subj = data.message.subject || '';
        const body = data.message.message || data.message.body || data.message.content || '';
        const when = data.message.created_at || data.message.date || '';
        const formatted = `From: ${from} — ${subj}\n${body}\n${when ? new Date(when).toLocaleString() : ''}`;
        displayMessage(formatted, 'success');
      } else {
        displayMessage('Could not load message details.', 'error');
      }
    })
    .catch((e) => {
      console.error('Error viewing parent message:', e);
      displayMessage('Network error loading message.', 'error');
    });
};

function openReplyModal(messageId, receiverId, receiverName, subject) {
  const modal = document.getElementById('admin-reply-modal');
  if (!modal) return;
  document.getElementById('reply_receiver_id').value = receiverId || '';
  document.getElementById('reply-to-name').innerText = receiverName || 'Parent';
  document.getElementById('reply-subject').value = subject ? ('Re: ' + subject) : '';
  document.getElementById('reply-message-text').value = '';
  modal.style.display = 'block';
}

function handleAdminMessage(event) {
  event.preventDefault();
  const recipient = document.getElementById('admin-recipient')?.value || 'parents';
  const subject = document.getElementById('admin-subject')?.value || '';
  const message = document.getElementById('admin-message-text')?.value || '';

  if (!message) {
    displayMessage('Message content is required.', 'error');
    return;
  }

  const formData = new FormData();
  formData.append('action', 'send_admin_message');
  formData.append('recipient', recipient);
  formData.append('subject', subject);
  formData.append('message', message);

  fetch(GENERAL_HANDLER_URL, { method: 'POST', body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message || 'Message sent.', data.success ? 'success' : 'error');
      if (data.success) {
        event.target.reset();
        loadParentMessages();
      }
    })
    .catch((e) => {
      console.error('Error sending admin message:', e);
      displayMessage('Network error. Could not send message.', 'error');
    });
}

// --- Dashboard Stats ---
function loadDashboardStats() {
  const formData = new FormData();
  formData.append("action", "get_stats");

  fetch(USER_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.stats) {
        document.getElementById("total-students").innerText = data.stats.total_students || 0;
        document.getElementById("total-teachers").innerText = data.stats.total_teachers || 0;
        document.getElementById("pending-users-count").innerText = data.stats.pending_users || 0;
        const pendingPayments = document.querySelector('[data-pending="payments"]');
        if (pendingPayments) pendingPayments.innerText = data.stats.pending_payments || 0;
      }
    })
    .catch((e) => console.error("Stats error:", e));
}

// --- Pending Users ---
function fetchAndRenderPendingUsers() {
  const homeTbody = document.getElementById("home-pending-users-tbody");
  const umTbody = document.getElementById("um-pending-users-tbody");
  const pendingCountSpan = document.getElementById("pending-users-count");

  const loadingRow = '<tr><td colspan="6" style="text-align: center;">Loading...</td></tr>';
  if (homeTbody) homeTbody.innerHTML = loadingRow;
  if (umTbody) umTbody.innerHTML = loadingRow;

  const formData = new FormData();
  formData.append("action", "fetch_pending_users");

  fetch(USER_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => {
      if (!r.ok) throw new Error('Network response was not ok');
      return r.json();
    })
    .then((data) => {
      if (data.success && data.users) {
        const users = data.users;
        if (pendingCountSpan) pendingCountSpan.innerText = users.length;

        if (users.length === 0) {
          if (homeTbody) homeTbody.innerHTML = '<tr><td colspan="4">No pending users.</td></tr>';
          if (umTbody) umTbody.innerHTML = '<tr><td colspan="6">No pending registrations.</td></tr>';
          return;
        }

        // Dashboard home (max 5)
        if (homeTbody) {
          homeTbody.innerHTML = users.slice(0, 5).map((u) => `
            <tr>
              <td>${u.username}</td>
              <td>${u.role.charAt(0).toUpperCase() + u.role.slice(1)}</td>
              <td>${new Date(u.created_at).toLocaleDateString()}</td>
              <td>
                <button class="action-btn approve-btn" onclick="approveUser(${u.id})"><i class="fas fa-check"></i> Approve</button>
                <button class="action-btn reject-btn" onclick="rejectUser(${u.id})"><i class="fas fa-times"></i></button>
              </td>
            </tr>
          `).join("");
        }

        // User management full list
        if (umTbody) {
          umTbody.innerHTML = users.map((u) => `
            <tr>
              <td>${u.id}</td>
              <td>${u.username}</td>
              <td>${u.email}</td>
              <td>${u.role.charAt(0).toUpperCase() + u.role.slice(1)}</td>
              <td>${new Date(u.created_at).toLocaleDateString()}</td>
              <td>
                <button class="action-btn approve-btn" onclick="approveUser(${u.id})">Approve</button>
                <button class="action-btn reject-btn" onclick="rejectUser(${u.id})">Reject</button>
              </td>
            </tr>
          `).join("");
        }
      }
    })
    .catch((e) => console.error("Pending users error:", e));
}

// --- Approve/Reject User ---
window.approveUser = function (userId) {
  if (!confirm(`Approve User ID: ${userId}?`)) return;

  const formData = new FormData();
  formData.append("action", "approve_user");
  formData.append("user_id", userId);

  fetch(USER_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        fetchAndRenderPendingUsers();
        loadDashboardStats();
        fetchAndRenderAllUsers();
      }
    });
};

window.rejectUser = function (userId) {
  if (!confirm(`Reject User ID: ${userId}?`)) return;

  const formData = new FormData();
  formData.append("action", "reject_user");
  formData.append("user_id", userId);

  fetch(USER_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        fetchAndRenderPendingUsers();
        loadDashboardStats();
      }
    });
};

// --- All Users CRUD ---
function fetchAndRenderAllUsers() {
  const tableBody = document.getElementById("all-users-tbody");
  if (!tableBody) return;

  tableBody.innerHTML = '<tr><td colspan="5">Loading...</td></tr>';

  const formData = new FormData();
  formData.append("action", "fetch_all_users");

  fetch(USER_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => {
      if (!r.ok) throw new Error('Network response was not ok');
      return r.json();
    })
    .then((data) => {
      if (data.success && data.users) {
        if (data.users.length === 0) {
          tableBody.innerHTML = '<tr><td colspan="5">No approved users.</td></tr>';
          return;
        }

        tableBody.innerHTML = data.users.map((u) => `
          <tr>
            <td>${u.id}</td>
            <td>${u.username || '-'}</td>
            <td>${u.email || '-'}</td>
            <td>${u.role ? u.role.charAt(0).toUpperCase() + u.role.slice(1) : '-'}</td>
            <td>
              <button class="action-btn edit-btn" onclick="openEditModal(${u.id}, '${(u.username || '').replace(/'/g, "\\'")}', '${(u.email || '').replace(/'/g, "\\'")}', '${u.role || ''}')">
                <i class="fas fa-edit"></i> Edit
              </button>
              <button class="action-btn delete-btn" onclick="deleteUser(${u.id})">
                <i class="fas fa-trash"></i> Delete
              </button>
            </td>
          </tr>
        `).join("");
      } else {
        tableBody.innerHTML = '<tr><td colspan="5">Error loading users: ' + (data.message || 'Unknown error') + '</td></tr>';
      }
    })
    .catch((error) => {
      console.error("Error fetching all users:", error);
      tableBody.innerHTML = '<tr><td colspan="5" style="color: red;">Error loading users. Please refresh.</td></tr>';
    });
}

function handleAddUser(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  formData.append("action", "add_user");

  fetch(USER_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        event.target.reset();
        fetchAndRenderAllUsers();
        loadDashboardStats();
      }
    });
}

window.deleteUser = function (userId) {
  if (!confirm(`Delete User ID: ${userId}? This cannot be undone.`)) return;

  const formData = new FormData();
  formData.append("action", "delete_user");
  formData.append("user_id", userId);

  fetch(USER_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => {
      if (!r.ok) throw new Error('Network response was not ok');
      return r.json();
    })
    .then((data) => {
      displayMessage(data.message || (data.success ? 'User deleted successfully' : 'Failed to delete user'), data.success ? "success" : "error");
      if (data.success) {
        fetchAndRenderAllUsers();
        loadDashboardStats();
      }
    })
    .catch((error) => {
      console.error("Error deleting user:", error);
      displayMessage("Network error. Could not delete user.", "error");
    });
};

// --- Edit User Modal ---
window.openEditModal = function (id, username, email, role) {
  document.getElementById("edit_user_id").value = id;
  document.getElementById("edit-username-display").innerText = username;
  document.getElementById("edit_email").value = email;
  document.getElementById("edit_role").value = role;
  document.getElementById("edit_password").value = "";
  document.getElementById("edit-user-modal").style.display = "block";
};

function handleEditUser(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  formData.append("action", "edit_user");

  fetch(USER_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        document.getElementById("edit-user-modal").style.display = "none";
        fetchAndRenderAllUsers();
      }
    });
}

// --- Academic Management ---
function handleAddClass(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  formData.append("action", "add_class");
  // Ensure section field name is correct
  const section = document.getElementById("section").value;
  formData.set("section", section);

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        event.target.reset();
        populateClassDropdowns();
        fetchExistingClasses();
      }
    })
    .catch((error) => {
      console.error("Error adding class:", error);
      displayMessage("Network error. Could not add class.", "error");
    });
}

function handleAddSubject(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  formData.append("action", "add_subject");
  formData.append("class_id", document.getElementById("subject_class_id").value);

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        event.target.reset();
        fetchExistingSubjects();
        populateClassDropdowns();
      }
    })
    .catch((error) => {
      console.error("Error adding subject:", error);
      displayMessage("Network error. Could not add subject.", "error");
    });
}

function populateClassDropdowns() {
  const selects = [
    document.getElementById("subject_class_id"),
    document.getElementById("fee_class"),
    document.getElementById("assign-class-select"),
    document.getElementById("assign-student-class-select"),
    document.getElementById("notice-class-select"),
    document.getElementById("timetable-class-select"),
    document.getElementById("view-timetable-class")
  ];

  const formData = new FormData();
  formData.append("action", "fetch_classes");

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => {
      if (!r.ok) throw new Error('Network response was not ok');
      return r.json();
    })
    .then((data) => {
      if (data.success && data.classes) {
        selects.forEach((select) => {
          if (!select) return;
          const isViewSelect = select.id === "view-timetable-class";
          select.innerHTML = isViewSelect 
            ? '<option value="">-- All Classes --</option>'
            : '<option value="">-- Select Class --</option>';
          data.classes.forEach((cls) => {
            select.innerHTML += `<option value="${cls.id}">${cls.class_name} - ${cls.section}</option>`;
          });
        });
      } else {
        console.error("Failed to fetch classes:", data.message);
      }
    })
    .catch((error) => {
      console.error("Error populating class dropdowns:", error);
      displayMessage("Error loading classes. Please refresh the page.", "error");
    });
}

function fetchExistingClasses() {
  const tbody = document.getElementById("existing-classes-tbody");
  if (!tbody) return;

  const formData = new FormData();
  formData.append("action", "fetch_classes");

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.classes) {
        if (data.classes.length === 0) {
          tbody.innerHTML = '<tr><td colspan="5">No classes found.</td></tr>';
          return;
        }

        tbody.innerHTML = data.classes.map((cls) => `
          <tr>
            <td>${cls.id}</td>
            <td>${cls.class_name}</td>
            <td>${cls.section || '-'}</td>
            <td>${cls.subject_count || 0}</td>
            <td>${cls.student_count || 0}</td>
            <td>
              <button class="action-btn delete-btn" onclick="deleteClass(${cls.id})">
                <i class="fas fa-trash"></i> Delete
              </button>
            </td>
          </tr>
        `).join("");
      }
    })
    .catch((error) => {
      console.error("Error fetching classes:", error);
      if (tbody) tbody.innerHTML = '<tr><td colspan="5">Error loading classes.</td></tr>';
    });
}

function fetchExistingSubjects() {
  const tbody = document.getElementById("existing-subjects-tbody");
  if (!tbody) return;

  const formData = new FormData();
  formData.append("action", "fetch_subjects");

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.subjects) {
        if (data.subjects.length === 0) {
          tbody.innerHTML = '<tr><td colspan="5">No subjects found.</td></tr>';
          return;
        }

        tbody.innerHTML = data.subjects.map((sub) => `
          <tr>
            <td>${sub.id}</td>
            <td>${sub.subject_name}</td>
            <td>${sub.subject_code || '-'}</td>
            <td>${sub.class_name} ${sub.section || ''}</td>
            <td>
              <button class="action-btn delete-btn" onclick="deleteSubject(${sub.id})">
                <i class="fas fa-trash"></i> Delete
              </button>
            </td>
          </tr>
        `).join("");
      }
    })
    .catch((error) => {
      console.error("Error fetching subjects:", error);
      if (tbody) tbody.innerHTML = '<tr><td colspan="5">Error loading subjects.</td></tr>';
    });
}

window.deleteSubject = function(subjectId) {
  if (!confirm(`Delete Subject ID: ${subjectId}?`)) return;

  const formData = new FormData();
  formData.append("action", "delete_subject");
  formData.append("subject_id", subjectId);

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        fetchExistingSubjects();
      }
    })
    .catch((error) => {
      console.error("Error deleting subject:", error);
      displayMessage("Error deleting subject.", "error");
    });
};

window.deleteClass = function (classId) {
  if (!confirm(`Delete Class ID: ${classId}?`)) return;

  const formData = new FormData();
  formData.append("action", "delete_class");
  formData.append("class_id", classId);

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        fetchExistingClasses();
        populateClassDropdowns();
      }
    });
};

// --- Notice Board ---
function publishNotice(event) {
  event.preventDefault();
  const title = document.getElementById("notice-title")?.value;
  const content = document.getElementById("notice-content")?.value;
  const targetAudience = document.getElementById("notice-audience")?.value || 'all';
  const priority = document.getElementById("notice-priority")?.value || 'normal';
  const targetClassId = targetAudience === 'specific_class' ? document.getElementById("notice-class-select")?.value : null;
  const expiryDate = document.getElementById("notice-expiry")?.value || null;

  if (!title || !content) {
    displayMessage("Title and content required.", "error");
    return;
  }

  const formData = new FormData();
  formData.append("action", "publish_notice");
  formData.append("title", title);
  formData.append("content", content);
  formData.append("target_audience", targetAudience);
  formData.append("priority", priority);
  if (targetClassId) formData.append("target_class_id", targetClassId);
  if (expiryDate) formData.append("expiry_date", expiryDate);

  fetch(GENERAL_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        document.getElementById("notice-form").reset();
        loadAllNotices();
      }
    });
}

function loadAllNotices() {
  const formData = new FormData();
  formData.append("action", "fetch_all_notices");

  fetch(GENERAL_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      const tbody = document.getElementById("all-notices-tbody");
      if (data.success && data.notices) {
        if (data.notices.length === 0) {
          tbody.innerHTML = '<tr><td colspan="6">No notices published yet.</td></tr>';
          return;
        }

        tbody.innerHTML = data.notices.map((n) => {
          const target = n.target_class_id ? `${n.class_name} ${n.section}` : n.target_audience;
          const statusBadge = n.is_active ? '<span style="color: green">Active</span>' : '<span style="color: red">Inactive</span>';
          const priorityBadge = n.priority === 'urgent' ? '<span style="color: red">Urgent</span>' : 
                               n.priority === 'high' ? '<span style="color: orange">High</span>' : n.priority;
          
          return `
            <tr>
              <td>${n.title}</td>
              <td>${target}</td>
              <td>${priorityBadge}</td>
              <td>${new Date(n.publish_date).toLocaleDateString()}</td>
              <td>${statusBadge}</td>
              <td>
                <button class="action-btn delete-btn" onclick="deleteNotice(${n.id})">
                  <i class="fas fa-trash"></i> Delete
                </button>
              </td>
            </tr>
          `;
        }).join("");
      }
    });
}

window.deleteNotice = function(noticeId) {
  if (!confirm("Delete this notice?")) return;
  
  const formData = new FormData();
  formData.append("action", "delete_notice");
  formData.append("notice_id", noticeId);

  fetch(GENERAL_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) loadAllNotices();
    });
};

// --- Financial Management ---
function fetchFinancialOverview() {
  const formData = new FormData();
  formData.append("action", "get_finance_stats");

  fetch(FINANCE_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.stats) {
        const pendingEl = document.getElementById("pending-fees-amount");
        if (pendingEl) pendingEl.innerText = `ETB ${data.stats.pending_fees || 0}`;
        
        // Update total revenue
        const revenueEl = document.querySelector('.stat-card span[style*="2e7d32"]');
        if (revenueEl && data.stats.total_revenue) {
          revenueEl.innerText = `ETB ${data.stats.total_revenue.toLocaleString()}`;
        }
        
        // Update collection rate
        const totalExpected = parseFloat(data.stats.total_revenue || 0) + parseFloat(data.stats.pending_fees || 0);
        const collectionRateEl = document.querySelector('.stat-card span[style*="0277bd"]');
        if (collectionRateEl && totalExpected > 0) {
          const rate = Math.round((data.stats.total_revenue / totalExpected) * 100);
          collectionRateEl.innerText = `${rate}%`;
        }
      }
    })
    .catch((e) => console.error("Finance stats error:", e));
}

function handleSetFee(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  formData.append("action", "set_fee");
  formData.append("class_id", document.getElementById("fee_class").value);
  formData.append("fee_type", "tuition");

  fetch(FINANCE_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
    });
}

// --- Teacher Assignment Functions ---
function loadTeachersForAssignment() {
  const formData = new FormData();
  formData.append("action", "fetch_teachers");

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.teachers) {
        const select = document.getElementById("assign-teacher-select");
        if (select) {
          select.innerHTML = '<option value="">-- Select Teacher --</option>';
          data.teachers.forEach((t) => {
            select.innerHTML += `<option value="${t.id}">${t.full_name} (${t.username})</option>`;
          });
        }
      }
    });
}

window.loadSubjectsForAssignment = function() {
  const classId = document.getElementById("assign-class-select").value;
  const subjectSelect = document.getElementById("assign-subject-select");
  
  if (!classId) {
    subjectSelect.innerHTML = '<option value="">-- Select Class First --</option>';
    return;
  }

  const formData = new FormData();
  formData.append("action", "fetch_subjects");
  formData.append("class_id", classId);

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.subjects) {
        subjectSelect.innerHTML = '<option value="">-- Select Subject --</option>';
        data.subjects.forEach((s) => {
          subjectSelect.innerHTML += `<option value="${s.id}">${s.subject_name}</option>`;
        });
      }
    });
};

function handleAssignTeacher(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  formData.append("action", "assign_teacher");

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        event.target.reset();
        loadTeacherAssignments();
      }
    });
}

function loadTeacherAssignments() {
  const tbody = document.getElementById("teacher-assignments-tbody");
  if (!tbody) return;

  const formData = new FormData();
  formData.append("action", "fetch_teacher_assignments");

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.assignments) {
        if (data.assignments.length === 0) {
          tbody.innerHTML = '<tr><td colspan="4">No teacher assignments yet.</td></tr>';
          return;
        }
        
        tbody.innerHTML = data.assignments.map((a) => `
          <tr>
            <td>${a.teacher_name || '-'}</td>
            <td>${a.class_name || '-'} ${a.section || ''}</td>
            <td>${a.subject_name || '-'}</td>
            <td>
              <button class="action-btn delete-btn" onclick="removeTeacherAssignment(${a.id})">
                <i class="fas fa-trash"></i> Remove
              </button>
            </td>
          </tr>
        `).join("");
      } else {
        tbody.innerHTML = '<tr><td colspan="4">Error loading assignments.</td></tr>';
      }
    })
    .catch((error) => {
      console.error("Error loading teacher assignments:", error);
      if (tbody) tbody.innerHTML = '<tr><td colspan="4">Error loading assignments.</td></tr>';
    });
}

window.removeTeacherAssignment = function(assignmentId) {
  if (!confirm("Remove this teacher assignment?")) return;

  const formData = new FormData();
  formData.append("action", "remove_teacher_assignment");
  formData.append("assignment_id", assignmentId);

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) loadTeacherAssignments();
    });
};

// --- Student Assignment Functions ---
function loadStudentsForAssignment() {
  const formData = new FormData();
  formData.append("action", "fetch_students");

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.students) {
        const select = document.getElementById("assign-student-select");
        if (select) {
          select.innerHTML = '<option value="">-- Select Student --</option>';
          data.students.forEach((s) => {
            const classInfo = s.class_name ? ` (${s.class_name} ${s.section})` : ' (No Class)';
            select.innerHTML += `<option value="${s.id}">${s.full_name}${classInfo}</option>`;
          });
        }
      }
    });
}

function handleAssignStudent(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  formData.append("action", "assign_student_class");

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        event.target.reset();
        loadAllStudents();
        loadStudentsForAssignment();
      }
    });
}

function loadAllStudents() {
  const tbody = document.getElementById("all-students-tbody");
  if (!tbody) return;

  const formData = new FormData();
  formData.append("action", "fetch_students");

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.students) {
        if (data.students.length === 0) {
          tbody.innerHTML = '<tr><td colspan="5">No students registered.</td></tr>';
          return;
        }
        
        tbody.innerHTML = data.students.map((s) => `
          <tr>
            <td>${s.full_name || '-'}</td>
            <td>${s.roll_number || '-'}</td>
            <td>${s.class_name ? s.class_name + ' ' + (s.section || '') : 'Not Assigned'}</td>
            <td>${s.email || '-'}</td>
            <td>
              <button class="action-btn edit-btn" onclick="assignStudentToClass(${s.id}, '${s.full_name || 'Student'}')">
                <i class="fas fa-edit"></i> Assign Class
              </button>
            </td>
          </tr>
        `).join("");
      } else {
        tbody.innerHTML = '<tr><td colspan="5">Error loading students.</td></tr>';
      }
    })
    .catch((error) => {
      console.error("Error loading students:", error);
      if (tbody) tbody.innerHTML = '<tr><td colspan="5">Error loading students.</td></tr>';
    });
}

window.assignStudentToClass = function(studentId, studentName) {
  const classId = prompt(`Assign ${studentName} to which class?\n(Enter Class ID from the list)`);
  if (!classId) return;

  const formData = new FormData();
  formData.append("action", "assign_student_class");
  formData.append("student_id", studentId);
  formData.append("class_id", classId);

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) loadAllStudents();
    });
};

// --- Results Approval Functions ---
function loadPendingResults() {
  const formData = new FormData();
  formData.append("action", "fetch_pending_results");

  fetch(APPROVAL_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      const tbody = document.getElementById("pending-results-tbody");
      if (data.success && data.results) {
        if (data.results.length === 0) {
          tbody.innerHTML = '<tr><td colspan="7">No pending results for approval.</td></tr>';
          return;
        }
        
        tbody.innerHTML = data.results.map((r) => `
          <tr>
            <td>${r.exam_name}</td>
            <td>${r.subject_name}</td>
            <td>${r.class_name} ${r.section}</td>
            <td>${r.teacher_name}</td>
            <td>${r.student_count}</td>
            <td>${new Date(r.exam_date).toLocaleDateString()}</td>
            <td>
              <button class="action-btn approve-btn" onclick="approveResults(${r.exam_id})">
                <i class="fas fa-check"></i> Approve
              </button>
              <button class="action-btn reject-btn" onclick="rejectResults(${r.exam_id})">
                <i class="fas fa-times"></i> Reject
              </button>
              <button class="action-btn edit-btn" onclick="viewResultDetails(${r.exam_id})">
                <i class="fas fa-eye"></i> View
              </button>
            </td>
          </tr>
        `).join("");
      }
    });
}

function loadApprovedResults() {
  const formData = new FormData();
  formData.append("action", "fetch_approved_results");

  fetch(APPROVAL_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      const tbody = document.getElementById("approved-results-tbody");
      if (data.success && data.results) {
        if (data.results.length === 0) {
          tbody.innerHTML = '<tr><td colspan="5">No approved results yet.</td></tr>';
          return;
        }
        
        tbody.innerHTML = data.results.map((r) => `
          <tr>
            <td>${r.exam_name}</td>
            <td>${r.subject_name}</td>
            <td>${r.class_name} ${r.section}</td>
            <td>${r.student_count}</td>
            <td>${new Date(r.approved_date).toLocaleDateString()}</td>
          </tr>
        `).join("");
      }
    });
}

window.approveResults = function(examId) {
  if (!confirm("Approve and publish these results? They will be visible to students and parents.")) return;

  const formData = new FormData();
  formData.append("action", "approve_results");
  formData.append("exam_id", examId);

  fetch(APPROVAL_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        loadPendingResults();
        loadApprovedResults();
      }
    });
};

window.rejectResults = function(examId) {
  if (!confirm("Reject these results? They will not be published.")) return;

  const formData = new FormData();
  formData.append("action", "reject_results");
  formData.append("exam_id", examId);

  fetch(APPROVAL_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) loadPendingResults();
    });
};

window.viewResultDetails = function(examId) {
  const formData = new FormData();
  formData.append("action", "view_result_details");
  formData.append("exam_id", examId);

  fetch(APPROVAL_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.details) {
        let detailsHtml = '<h4>Result Details</h4><table class="data-table"><thead><tr><th>Student</th><th>Roll No</th><th>Marks</th><th>Total</th><th>Grade</th></tr></thead><tbody>';
        data.details.forEach((d) => {
          detailsHtml += `<tr><td>${d.student_name || '-'}${d.remarks ? ' <small>(' + (d.remarks || '') + ')</small>' : ''}</td><td>${d.roll_number || '-'}</td><td>${d.marks_obtained}</td><td>${d.total_marks}</td><td>${d.grade || '-'}</td></tr>`;
        });
        detailsHtml += '</tbody></table>';

        // Populate and show modal (assumes modal element with id 'result-details-modal')
        const modal = document.getElementById('result-details-modal');
        const modalContent = document.getElementById('result-details-content');
        if (modal && modalContent) {
          modalContent.innerHTML = `<span class="close-btn" onclick="document.getElementById('result-details-modal').style.display='none'">&times;</span>` + detailsHtml;
          modal.style.display = 'block';
        } else {
          // Fallback to alert if modal not present
          alert(data.details.map(d => `${d.student_name || '-'} | Roll: ${d.roll_number || '-'} | Marks: ${d.marks_obtained}/${d.total_marks} | Grade: ${d.grade || '-'}`).join('\n'));
        }
      }
    });
};

// --- Attendance Approval Functions ---
window.loadPendingAttendance = function() {
  const dateInput = document.getElementById("attendance-date-filter");
  const date = dateInput ? dateInput.value || new Date().toISOString().split('T')[0] : new Date().toISOString().split('T')[0];
  
  const formData = new FormData();
  formData.append("action", "fetch_pending_attendance");
  formData.append("date", date);

  fetch(APPROVAL_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      const tbody = document.getElementById("pending-attendance-tbody");
      if (data.success && data.attendance) {
        if (data.attendance.length === 0) {
          tbody.innerHTML = '<tr><td colspan="7">No pending attendance for this date.</td></tr>';
          return;
        }
        
        tbody.innerHTML = data.attendance.map((a) => `
          <tr>
            <td>${a.date}</td>
            <td>${a.class_name} ${a.section || ''}</td>
            <td>${a.teacher_name}</td>
            <td>${a.present_count}</td>
            <td>${a.absent_count}</td>
            <td>${a.total_count}</td>
            <td>
              <button class="action-btn approve-btn" onclick="approveAttendance('${a.date}', ${a.class_id})">
                <i class="fas fa-check"></i> Approve
              </button>
            </td>
          </tr>
        `).join("");
      }
    });
};

window.approveAttendance = function(date, classId) {
  if (!confirm(`Approve attendance for ${date}?`)) return;

  const formData = new FormData();
  formData.append("action", "approve_attendance");
  formData.append("date", date);
  formData.append("class_id", classId);

  fetch(APPROVAL_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) loadPendingAttendance();
    });
};

// --- Timetable Management ---
function loadTimetableDropdowns() {
  // Load classes - populateClassDropdowns already handles timetable dropdowns
  const formData = new FormData();
  formData.append("action", "fetch_classes");

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => {
      if (!r.ok) throw new Error('Network response was not ok');
      return r.json();
    })
    .then((data) => {
      if (data.success && data.classes) {
        const selects = [
          document.getElementById("timetable-class-select"),
          document.getElementById("view-timetable-class")
        ];
        
        selects.forEach((select, index) => {
          if (!select) return;
          const isViewSelect = index === 1;
          select.innerHTML = isViewSelect 
            ? '<option value="">-- All Classes --</option>'
            : '<option value="">-- Select Class --</option>';
          data.classes.forEach((cls) => {
            select.innerHTML += `<option value="${cls.id}">${cls.class_name} - ${cls.section}</option>`;
          });
        });
      }
    })
    .catch((error) => {
      console.error("Error loading timetable classes:", error);
    });
  
  // Load teachers for timetable
  const teacherFormData = new FormData();
  teacherFormData.append("action", "fetch_teachers");

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: teacherFormData })
    .then((r) => {
      if (!r.ok) throw new Error('Network response was not ok');
      return r.json();
    })
    .then((data) => {
      if (data.success && data.teachers) {
        const teacherSelect = document.getElementById("timetable-teacher-select");
        if (teacherSelect) {
          teacherSelect.innerHTML = '<option value="">-- Select Teacher --</option>';
          data.teachers.forEach((t) => {
            teacherSelect.innerHTML += `<option value="${t.id}">${t.full_name} (${t.username || ''})</option>`;
          });
        }
      }
    })
    .catch((error) => {
      console.error("Error loading teachers for timetable:", error);
    });
}

window.loadTimetableSubjects = function() {
  const classId = document.getElementById("timetable-class-select").value;
  const subjectSelect = document.getElementById("timetable-subject-select");
  
  if (!classId) {
    subjectSelect.innerHTML = '<option value="">-- Select Class First --</option>';
    return;
  }

  const formData = new FormData();
  formData.append("action", "fetch_subjects_by_class");
  formData.append("class_id", classId);

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.subjects) {
        subjectSelect.innerHTML = '<option value="">-- Select Subject --</option>';
        data.subjects.forEach((s) => {
          subjectSelect.innerHTML += `<option value="${s.id}">${s.subject_name} (${s.subject_code || 'N/A'})</option>`;
        });
      }
    });
};

function handleAddTimetable(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  formData.append("action", "add_timetable");

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        event.target.reset();
        loadTimetableForClass();
      }
    });
}

window.loadTimetableForClass = function() {
  const classId = document.getElementById("view-timetable-class")?.value || '';
  const tbody = document.getElementById("timetable-tbody");
  
  if (!tbody) return;
  
  tbody.innerHTML = '<tr><td colspan="7">Loading timetable...</td></tr>';

  const formData = new FormData();
  formData.append("action", "fetch_timetable");
  if (classId) formData.append("class_id", classId);

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => {
      if (!r.ok) throw new Error('Network response was not ok');
      return r.json();
    })
    .then((data) => {
      if (data.success && data.timetable) {
        if (data.timetable.length === 0) {
          tbody.innerHTML = '<tr><td colspan="7">No timetable entries found.</td></tr>';
          return;
        }

        tbody.innerHTML = data.timetable.map((t) => `
          <tr>
            <td>${t.day_of_week || '-'}</td>
            <td>${t.start_time || '-'} - ${t.end_time || '-'}</td>
            <td>${t.class_name || '-'} ${t.section || ''}</td>
            <td>${t.subject_name || '-'}</td>
            <td>${t.teacher_name || '-'}</td>
            <td>${t.room_number || '-'}</td>
            <td>
              <button class="action-btn delete-btn" onclick="deleteTimetableEntry(${t.id})">
                <i class="fas fa-trash"></i> Delete
              </button>
            </td>
          </tr>
        `).join("");
      } else {
        tbody.innerHTML = '<tr><td colspan="7">Error loading timetable data.</td></tr>';
      }
    })
    .catch((error) => {
      console.error("Error loading timetable:", error);
      tbody.innerHTML = '<tr><td colspan="7">Error loading timetable. Please refresh.</td></tr>';
    });
};

window.deleteTimetableEntry = function(timetableId) {
  if (!confirm("Delete this timetable entry?")) return;

  const formData = new FormData();
  formData.append("action", "delete_timetable");
  formData.append("timetable_id", timetableId);

  fetch(ACADEMIC_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) loadTimetableForClass();
    });
};

// --- System Settings ---
function loadSystemSettings() {
  const formData = new FormData();
  formData.append("action", "fetch_settings");

  fetch(GENERAL_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.settings) {
        const settings = data.settings;
        if (document.getElementById("school_name")) document.getElementById("school_name").value = settings.school_name || '';
        if (document.getElementById("current_year")) document.getElementById("current_year").value = settings.academic_year || '';
        if (document.getElementById("school_email")) document.getElementById("school_email").value = settings.school_email || '';
        if (document.getElementById("school_phone")) document.getElementById("school_phone").value = settings.school_phone || '';
        if (document.getElementById("school_address")) document.getElementById("school_address").value = settings.school_address || '';
      }
    });
}

function handleSaveSettings(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  formData.append("action", "update_settings");

  fetch(GENERAL_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
    });
}

// --- Payment Verification ---
function loadPendingPayments() {
  const formData = new FormData();
  formData.append("action", "fetch_pending_payments");

  fetch(FINANCE_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      const tbody = document.getElementById("pending-payments-tbody");
      if (data.success && data.payments) {
        if (data.payments.length === 0) {
          tbody.innerHTML =
            '<tr><td colspan="8">No pending payments.</td></tr>';
          return;
        }

        tbody.innerHTML = data.payments
          .map((p) => {
            const statusBadge =
              p.status === "verified"
                ? '<span style="color: green">Verified</span>'
                : p.status === "pending"
                ? '<span style="color: orange">Pending</span>'
                : '<span style="color: red">Rejected</span>';

            return `
            <tr>
              <td>#${p.id}</td>
              <td>${p.student_name} (${p.class_name} ${p.section})</td>
              <td>${p.fee_type}</td>
              <td>ETB ${p.amount_paid || p.total_amount}</td>
              <td>${new Date(
                p.payment_date || p.created_at
              ).toLocaleDateString()}</td>
              <td>${p.payment_method || "Cash"}</td>
              <td>${statusBadge}</td>
              <td>
                ${
                  p.status === "pending"
                    ? `
                  <button class="action-btn approve-btn" onclick="verifyPayment(${p.id}, 'verified')">
                    <i class="fas fa-check"></i> Verify
                  </button>
                  <button class="action-btn reject-btn" onclick="verifyPayment(${p.id}, 'rejected')">
                    <i class="fas fa-times"></i> Reject
                  </button>
                `
                    : "-"
                }
              </td>
            </tr>
          `;
          })
          .join("");
      }
    });
}

window.verifyPayment = function (paymentId, status) {
  const action = status === "verified" ? "verify" : "reject";
  if (
    !confirm(
      `${action.charAt(0).toUpperCase() + action.slice(1)} this payment?`
    )
  )
    return;

  const formData = new FormData();
  formData.append("action", "verify_payment");
  formData.append("payment_id", paymentId);
  formData.append("status", status);

  fetch(FINANCE_HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        loadPendingPayments();
        fetchFinancialOverview();
      }
    });
};

// --- Admin Profile ---
function loadAdminProfile() {
  const formData = new FormData();
  formData.append('action', 'fetch_profile');

  fetch(GENERAL_HANDLER_URL, { method: 'POST', body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.profile) {
        const p = data.profile;
        const usernameEl = document.getElementById('profile-username');
        const emailEl = document.getElementById('profile-email');
        if (usernameEl) usernameEl.value = p.username || '';
        if (emailEl) emailEl.value = p.email || '';
      } else {
        console.warn('Profile not available:', data.message || data);
      }
    })
    .catch((e) => {
      console.error('Error loading profile:', e);
    });
}

function handleProfileSave(event) {
  event.preventDefault();
  const current = document.getElementById('current_password')?.value || '';
  const nw = document.getElementById('new_password')?.value || '';
  const confirmPw = document.getElementById('confirm_password')?.value || '';

  if (!current || !nw || !confirmPw) {
    displayMessage('All password fields are required.', 'error');
    return;
  }
  if (nw !== confirmPw) {
    displayMessage('New passwords do not match.', 'error');
    return;
  }

  const fd = new FormData();
  fd.append('action', 'change_password');
  fd.append('current_password', current);
  fd.append('new_password', nw);

  fetch(GENERAL_HANDLER_URL, { method: 'POST', body: fd })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message || 'Profile updated.', data.success ? 'success' : 'error');
      if (data.success) {
        document.getElementById('profile-form')?.reset();
        loadAdminProfile();
      }
    })
    .catch((e) => {
      console.error('Error updating profile:', e);
      displayMessage('Network error. Could not update profile.', 'error');
    });
}

// Attach reply form handler (if modal exists)
;(function() {
  const form = document.getElementById('admin-reply-form');
  if (!form) return;
  form.addEventListener('submit', function(e) {
    e.preventDefault();
    const recipient = document.getElementById('reply_receiver_id')?.value || '';
    const subject = document.getElementById('reply-subject')?.value || '';
    const message = document.getElementById('reply-message-text')?.value || '';
    if (!recipient || !message) {
      displayMessage('Recipient and message required.', 'error');
      return;
    }

    const fd = new FormData();
    fd.append('action', 'send_admin_message');
    fd.append('recipient', recipient);
    fd.append('subject', subject);
    fd.append('message', message);

    fetch(GENERAL_HANDLER_URL, { method: 'POST', body: fd })
      .then((r) => r.json())
      .then((data) => {
        displayMessage(data.message || 'Reply sent.', data.success ? 'success' : 'error');
        if (data.success) {
          document.getElementById('admin-reply-modal').style.display = 'none';
          loadParentMessages();
        }
      })
      .catch((err) => {
        console.error('Error sending reply:', err);
        displayMessage('Network error. Could not send reply.', 'error');
      });
  });
})();
