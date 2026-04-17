// Parent Dashboard Script
document.addEventListener("DOMContentLoaded", initParentDashboard);

const HANDLER_URL = "parent_handler.php";
const MESSAGE_AREA = document.getElementById("parent-message");
let childrenData = [];

// Caching helper for snappy UI and resilience on refresh
function cachedFetch(url, formData, cacheKey, onSuccess) {
  try {
    const cached = localStorage.getItem(cacheKey);
    if (cached) onSuccess(JSON.parse(cached));
  } catch (e) { console.warn('cache read error', cacheKey, e); }

  fetch(url, { method: 'POST', body: formData })
    .then((r) => r.json())
    .then((data) => {
      try { localStorage.setItem(cacheKey, JSON.stringify(data)); } catch (e) {}
      onSuccess(data);
    })
    .catch((err) => console.error('Fetch error', cacheKey, err));
}

function initParentDashboard() {
  console.log("Parent Dashboard initializing...");
  
  setupNavigation();
  // restore last active panel for parents
  try {
    const saved = localStorage.getItem('parentActivePanel');
    if (saved) {
      document.querySelectorAll('.nav-item').forEach((i) => i.classList.remove('active'));
      document.querySelectorAll('.content-panel').forEach((p) => p.classList.remove('active'));
      const nav = document.querySelector(`.nav-item[data-target="${saved}"]`);
      if (nav) { nav.classList.add('active'); document.getElementById(saved)?.classList.add('active'); }
    }
  } catch (e) {}
  loadProfile();
  loadChildren();
  loadNotices();
  loadMessages();
  
  // Set current month for attendance
  document.getElementById("attendance-month").value = new Date().getMonth() + 1;
  
  // Form handlers
  document.getElementById("profile-form")?.addEventListener("submit", handleUpdateProfile);
  document.getElementById("password-form")?.addEventListener("submit", handleChangePassword);
  document.getElementById("payment-form")?.addEventListener("submit", handleSubmitPayment);
  document.getElementById("message-form")?.addEventListener("submit", handleSendMessage);
  document.getElementById("link-student-form")?.addEventListener("submit", handleLinkStudent);
  // populate admin recipients for messaging
  loadMessageReceivers();
  
  console.log("Parent Dashboard ready.");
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
        try { localStorage.setItem('parentActivePanel', targetId); } catch (e) {}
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
  setTimeout(() => { MESSAGE_AREA.style.display = "none"; }, 5000);
}

// --- Load Profile ---
function loadProfile() {
  const formData = new FormData();
  formData.append("action", "get_profile");

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.profile) {
        const p = data.profile;
        document.getElementById("parent-name").innerText = p.full_name || p.username;
        document.getElementById("welcome-name").innerText = p.full_name || p.username;
        
        // Profile form
        document.getElementById("profile-name").value = p.full_name || '';
        document.getElementById("profile-phone").value = p.phone || '';
        document.getElementById("profile-occupation").value = p.occupation || '';
        document.getElementById("profile-relationship").value = p.relationship || 'guardian';
        document.getElementById("profile-address").value = p.address || '';
      }
    });
}

// --- Load Children ---
function loadChildren() {
  const formData = new FormData();
  formData.append("action", "get_children");
  cachedFetch(HANDLER_URL, formData, 'parent_children', (data) => {
    if (data && data.success && data.children) {
      childrenData = data.children;
      document.getElementById("children-count").innerText = `Children: ${data.children.length}`;
      renderChildrenOverview(data.children);
      renderChildrenList(data.children);
      populateChildSelects(data.children);
    }
  });
}

function renderChildrenOverview(children) {
  const container = document.getElementById("children-overview");
  
  if (children.length === 0) {
    container.innerHTML = '<p>No children linked to your account.</p>';
    return;
  }

  container.innerHTML = children.map((c) => {
    const attendanceRate = c.total_days > 0 ? Math.round((c.present_days / c.total_days) * 100) : 0;
    const attendanceClass = attendanceRate >= 80 ? 'attendance-good' : (attendanceRate >= 60 ? 'attendance-warning' : 'attendance-bad');
    
    return `
      <div class="child-card">
        <div style="display: flex; justify-content: space-between; align-items: center;">
          <div>
            <h3><i class="fas fa-user-graduate"></i> ${c.full_name}</h3>
            <p>Class: ${c.class_name || '-'} ${c.section || ''}</p>
            <p>Roll No: ${c.roll_number || '-'}</p>
          </div>
          <div style="text-align: right;">
            <p>Attendance: <span class="${attendanceClass}">${attendanceRate}%</span></p>
            <p>${c.present_days}/${c.total_days} days present</p>
          </div>
        </div>
      </div>
    `;
  }).join("");
}

function renderChildrenList(children) {
  const container = document.getElementById("children-list");
  
  if (children.length === 0) {
    container.innerHTML = '<p>No children linked to your account. Use the form above to link a student.</p>';
    return;
  }

  container.innerHTML = children.map((c) => `
    <div class="child-card">
      <div style="display: flex; justify-content: space-between; align-items: start;">
        <div style="flex: 1;">
          <h3><i class="fas fa-user-graduate"></i> ${c.full_name}</h3>
          <div class="grid-2-col">
            <div>
              <p><strong>Class:</strong> ${c.class_name || '-'} ${c.section || ''}</p>
              <p><strong>Roll Number:</strong> ${c.roll_number || '-'}</p>
              <p><strong>Email:</strong> ${c.email || '-'}</p>
            </div>
            <div>
              <p><strong>Phone:</strong> ${c.phone || '-'}</p>
              <p><strong>Date of Birth:</strong> ${c.date_of_birth || '-'}</p>
              <p><strong>Gender:</strong> ${c.gender ? c.gender.charAt(0).toUpperCase() + c.gender.slice(1) : '-'}</p>
            </div>
          </div>
        </div>
        <div style="margin-left: 20px;">
          <button class="action-btn delete-btn" onclick="unlinkStudent(${c.id}, '${c.full_name}')" style="padding: 8px 15px;">
            <i class="fas fa-unlink"></i> Unlink
          </button>
        </div>
      </div>
    </div>
  `).join("");
}

function populateChildSelects(children) {
  const selects = [
    document.getElementById("result-child-select"),
    document.getElementById("attendance-child-select"),
    document.getElementById("fee-child-select"),
    document.getElementById("message-child-select")
  ];

  selects.forEach((select) => {
    if (!select) return;
    select.innerHTML = '<option value="">-- Select Child --</option>';
    children.forEach((c) => {
      select.innerHTML += `<option value="${c.id}">${c.full_name} (${c.class_name || ''} ${c.section || ''})</option>`;
    });
  });
}

// --- Child Results ---
window.loadChildResults = function() {
  const childId = document.getElementById("result-child-select").value;
  const tbody = document.getElementById("child-results-tbody");
  
  if (!childId) {
    tbody.innerHTML = '<tr><td colspan="7">Select a child to view results</td></tr>';
    return;
  }

  const formData = new FormData();
  formData.append("action", "get_child_results");
  formData.append("child_id", childId);

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.results) {
        if (data.results.length === 0) {
          tbody.innerHTML = '<tr><td colspan="7">No results available yet.</td></tr>';
          return;
        }
        
        tbody.innerHTML = data.results.map((r) => {
          const percentage = ((r.marks_obtained / r.total_marks) * 100).toFixed(1);
          const gradeClass = getGradeClass(r.grade);
          return `
            <tr>
              <td>${r.exam_name}</td>
              <td>${r.subject_name}</td>
              <td>${new Date(r.exam_date).toLocaleDateString()}</td>
              <td>${r.marks_obtained}</td>
              <td>${r.total_marks}</td>
              <td>${percentage}%</td>
              <td><span class="grade-badge ${gradeClass}">${r.grade}</span></td>
            </tr>
          `;
        }).join("");
      }
    });
};

function getGradeClass(grade) {
  if (grade.startsWith('A')) return 'grade-A';
  if (grade.startsWith('B')) return 'grade-B';
  if (grade.startsWith('C')) return 'grade-C';
  if (grade.startsWith('D')) return 'grade-D';
  return 'grade-F';
}

// --- Child Attendance ---
window.loadChildAttendance = function() {
  const childId = document.getElementById("attendance-child-select").value;
  const month = document.getElementById("attendance-month").value;
  const tbody = document.getElementById("attendance-tbody");
  
  if (!childId) {
    tbody.innerHTML = '<tr><td colspan="4">Select a child to view attendance</td></tr>';
    return;
  }

  const formData = new FormData();
  formData.append("action", "get_child_attendance");
  formData.append("child_id", childId);
  formData.append("month", month);
  formData.append("year", new Date().getFullYear());

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success) {
        // Stats
        document.getElementById("total-days").innerText = data.stats.total;
        document.getElementById("present-count").innerText = data.stats.present;
        document.getElementById("absent-count").innerText = data.stats.absent;
        document.getElementById("attendance-rate").innerText = data.stats.rate + '%';
        
        if (data.attendance.length === 0) {
          tbody.innerHTML = '<tr><td colspan="4">No attendance records for this month.</td></tr>';
          return;
        }
        
        tbody.innerHTML = data.attendance.map((a) => {
          const date = new Date(a.date);
          const dayName = date.toLocaleDateString('en-US', { weekday: 'long' });
          const statusClass = a.status === 'present' || a.status === 'late' ? 'attendance-good' : 'attendance-bad';
          return `
            <tr>
              <td>${a.date}</td>
              <td>${dayName}</td>
              <td class="${statusClass}">${a.status.charAt(0).toUpperCase() + a.status.slice(1)}</td>
              <td>${a.remarks || '-'}</td>
            </tr>
          `;
        }).join("");
      }
    });
};

// --- Child Fees ---
window.loadChildFees = function () {
  const childSelect = document.getElementById("fee-child-select");
  const childId = childSelect ? childSelect.value : null;

  // 1. Reset UI to zero if no child is selected
  if (!childId) {
    if (document.getElementById("fee-paid"))
      document.getElementById("fee-paid").innerText = "ETB 0";
    if (document.getElementById("fee-pending"))
      document.getElementById("fee-pending").innerText = "ETB 0";
    if (document.getElementById("fee-total"))
      document.getElementById("fee-total").innerText = "ETB 0";

    const tbody = document.getElementById("payment-history-tbody");
    if (tbody)
      tbody.innerHTML =
        '<tr><td colspan="5">Select a child to view payments</td></tr>';
    return;
  }

  const formData = new FormData();
  formData.append("action", "get_child_fees");
  formData.append("child_id", childId);

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => {
      // Check if response is actually JSON
      if (!r.ok) throw new Error("Network response was not ok");
      return r.json();
    })
    .then((data) => {
      // 2. Safety Check: Ensure 'data' and expected keys exist before using them
      if (data && data.success) {
        // --- Update Totals (Safely) ---
        const totals = data.totals || { paid: 0, pending: 0, total: 0 };
        if (document.getElementById("fee-paid"))
          document.getElementById("fee-paid").innerText =
            "ETB " + (totals.paid || 0);
        if (document.getElementById("fee-pending"))
          document.getElementById("fee-pending").innerText =
            "ETB " + (totals.pending || 0);
        if (document.getElementById("fee-total"))
          document.getElementById("fee-total").innerText =
            "ETB " + (totals.total || 0);

        // --- Update Fee Type Dropdown (Safely) ---
        const feeSelect = document.getElementById("payment-fee-type");
        if (feeSelect) {
          feeSelect.innerHTML =
            '<option value="">-- Select Fee Type --</option>';
          if (Array.isArray(data.structure)) {
            data.structure.forEach((f) => {
              const type = f.fee_type
                ? f.fee_type.charAt(0).toUpperCase() + f.fee_type.slice(1)
                : "Unknown";
              feeSelect.innerHTML += `<option value="${f.id}">${type} - ETB ${f.amount}</option>`;
            });
          }
        }

        // --- Update Payment History Table (Safely) ---
        const tbody = document.getElementById("payment-history-tbody");
        if (tbody) {
          if (!data.payments || data.payments.length === 0) {
            tbody.innerHTML =
              '<tr><td colspan="5">No payment records.</td></tr>';
          } else {
            tbody.innerHTML = data.payments
              .map((p) => {
                const status = p.status || "pending";
                const statusClass =
                  status === "verified"
                    ? "attendance-good"
                    : "attendance-warning";
                const type = p.fee_type
                  ? p.fee_type.charAt(0).toUpperCase() + p.fee_type.slice(1)
                  : "Fee";

                return `
                                <tr>
                                    <td>${type}</td>
                                    <td>ETB ${p.amount_paid || 0}</td>
                                    <td>${p.payment_date || "N/A"}</td>
                                    <td>${p.payment_method || "N/A"}</td>
                                    <td class="${statusClass}">${
                  status.charAt(0).toUpperCase() + status.slice(1)
                }</td>
                                </tr>
                            `;
              })
              .join("");
          }
        }
      } else {
        console.error("Server returned success:false", data.message);
      }
    })
    .catch((error) => {
      console.error("Fetch error or JSON parse error:", error);
      // Optional: Display a small error message to the parent user here
    });
};
function handleSubmitPayment(event) {
  event.preventDefault();
  const childId = document.getElementById("fee-child-select").value;

  if (!childId) {
    displayMessage("Please select a child first.", "error");
    return;
  }

  const formData = new FormData(event.target);
  formData.append("action", "submit_payment");
  formData.append("child_id", childId);

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.redirect_url) {
        // REDIRECT TO CHAPA
        window.location.href = data.redirect_url;
      } else {
        displayMessage(data.message || "Something went wrong", "error");
      }
    })
    .catch((err) => {
      console.error("Raw response error:", err);
      displayMessage("Server error. Check the network tab.", "error");
    });
}
// --- Messages ---
// (Teacher messaging removed) -- parent messages are admin-only now.

window.loadMessageReceivers = function() {
  // Only admin recipients in this simplified flow
  const adminSelect = document.getElementById("message-admin-select");
  if (!adminSelect) return;
  adminSelect.style.display = 'block';
  adminSelect.required = true;

  const formData = new FormData();
  formData.append("action", "get_admins");

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.admins) {
        adminSelect.innerHTML = '<option value="">-- Select Administrator --</option>';
        data.admins.forEach((a) => {
          adminSelect.innerHTML += `<option value="${a.id}">${a.username}</option>`;
        });
      } else {
        adminSelect.innerHTML = '<option value="">-- No administrators found --</option>';
      }
    })
    .catch((error) => {
      console.error("Error loading admins:", error);
      adminSelect.innerHTML = '<option value="">-- Error loading administrators --</option>';
    });
};

function handleSendMessage(event) {
  event.preventDefault();
  
  // Receiver is admin only in this flow
  const adminSelect = document.getElementById("message-admin-select");
  const receiverId = adminSelect?.value || '';
  
  if (!receiverId) {
    displayMessage("Please select a recipient.", "error");
    return;
  }
  
  const formData = new FormData(event.target);
  formData.append("action", "send_message");
  formData.set("receiver_id", receiverId); // Override with correct value

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        event.target.reset();
        loadMessages(); // Reload inbox
        // keep admin select visible and reload admins
        loadMessageReceivers();
      }
    })
    .catch((error) => {
      console.error("Error sending message:", error);
      displayMessage("Network error. Please try again.", "error");
    });
}

function loadMessages() {
  const formData = new FormData();
  formData.append("action", "get_messages");
  const cacheKey = 'parent_messages';
  cachedFetch(HANDLER_URL, formData, cacheKey, (data) => {
    const inbox = document.getElementById("messages-inbox");
    if (inbox) inbox.style.display = 'block';
    if (data && data.success && data.messages) {
      if (data.messages.length === 0) { inbox.innerHTML = '<p>No messages.</p>'; return; }
      inbox.innerHTML = data.messages.map((m) => {
        const from = m.sender_name || m.from_username || 'Admin';
        const subj = m.subject || 'No Subject';
        const body = m.message || m.body || '';
        const when = m.created_at || m.date || '';
        return `
        <div style="border-bottom: 1px solid #eee; padding: 10px 0;">
          <strong>From: ${from}</strong>
          <p><strong>${subj}</strong></p>
          <p>${body}</p>
          <small>${when ? new Date(when).toLocaleString() : ''}</small>
        </div>
      `}).join("");
    }
  });
}

// --- Notices ---
function loadNotices() {
  const formData = new FormData();
  formData.append("action", "get_notices");

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      const noticesList = document.getElementById("notices-list");
      const recentNotices = document.getElementById("recent-notices");
      
      if (data.success && data.notices) {
        if (data.notices.length === 0) {
          noticesList.innerHTML = '<p>No notices available.</p>';
          recentNotices.innerHTML = '<li>No recent notices.</li>';
          return;
        }
        
        noticesList.innerHTML = data.notices.map((n) => `
          <div style="border-bottom: 1px solid #eee; padding: 15px 0;">
            <h4>${n.title}</h4>
            <p>${n.content}</p>
            <small>Posted on ${new Date(n.publish_date).toLocaleDateString()}</small>
          </div>
        `).join("");

        recentNotices.innerHTML = data.notices.slice(0, 3).map((n) => 
          `<li><strong>${n.title}</strong></li>`
        ).join("");

        // Pending fees summary
        let totalPending = 0;
        childrenData.forEach((c) => {
          // This would need actual fee data - simplified for now
        });
        document.getElementById("pending-fees-summary").innerHTML = 
          `<p>Check the Fees section for detailed information.</p>`;
      }
    });
}

// --- Profile Update ---
function handleUpdateProfile(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  formData.append("action", "update_profile");

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) loadProfile();
    });
}

function handleChangePassword(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  
  if (formData.get("new_password") !== formData.get("confirm_password")) {
    displayMessage("Passwords do not match.", "error");
    return;
  }
  
  formData.append("action", "change_password");

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) event.target.reset();
    });
}

// --- Link Student ---
function handleLinkStudent(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  formData.append("action", "link_student");

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        event.target.reset();
        loadChildren(); // Reload children list
      }
    })
    .catch((error) => {
      console.error("Error linking student:", error);
      displayMessage("Network error. Please try again.", "error");
    });
}

// --- Unlink Student ---
window.unlinkStudent = function(studentId, studentName) {
  if (!confirm(`Are you sure you want to unlink "${studentName}" from your account?`)) {
    return;
  }

  const formData = new FormData();
  formData.append("action", "unlink_student");
  formData.append("student_id", studentId);

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        loadChildren(); // Reload children list
      }
    })
    .catch((error) => {
      console.error("Error unlinking student:", error);
      displayMessage("Network error. Please try again.", "error");
    });
};
