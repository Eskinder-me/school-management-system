// Student Dashboard Script
document.addEventListener("DOMContentLoaded", initStudentDashboard);

const HANDLER_URL = "student_handler.php";
const MESSAGE_AREA = document.getElementById("student-message");

// Small caching helper: render cached data quickly, then refresh from server
function cachedFetch(url, formData, cacheKey, onSuccess) {
  try {
    const cached = localStorage.getItem(cacheKey);
    if (cached) {
      const parsed = JSON.parse(cached);
      if (parsed) onSuccess(parsed);
    }
  } catch (e) {
    console.warn('cache read error', cacheKey, e);
  }

  fetch(url, { method: 'POST', body: formData })
    .then((r) => r.json())
    .then((data) => {
      try { localStorage.setItem(cacheKey, JSON.stringify(data)); } catch (e) { /* ignore */ }
      onSuccess(data);
    })
    .catch((err) => console.error('Fetch error for', cacheKey, err));
}

function initStudentDashboard() {
  console.log("Student Dashboard initializing...");
  
  setupNavigation();
  // Restore last active panel to avoid defaulting to loading state on refresh
  try {
    const saved = localStorage.getItem('studentActivePanel');
    if (saved) {
      document.querySelectorAll('.nav-item').forEach((i) => i.classList.remove('active'));
      document.querySelectorAll('.content-panel').forEach((p) => p.classList.remove('active'));
      const nav = document.querySelector(`.nav-item[data-target="${saved}"]`);
      if (nav) { nav.classList.add('active'); document.getElementById(saved)?.classList.add('active'); }
    }
  } catch (e) { console.warn('Could not restore student panel', e); }
  loadProfile();
  loadDashboardStats();
  loadResults();
  loadSubjects();
  loadTimetable();
  loadFees();
  loadNotices();
  
  // Set current month for attendance
  document.getElementById("attendance-month").value = new Date().getMonth() + 1;
  loadAttendance();
  
  // Form handlers
  document.getElementById("password-form")?.addEventListener("submit", handleChangePassword);
  
  console.log("Student Dashboard ready.");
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
        try { localStorage.setItem('studentActivePanel', targetId); } catch (e) {}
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
        document.getElementById("student-name").innerText = p.full_name || p.username;
        document.getElementById("student-class").innerText = `Class: ${p.class_name || '-'} ${p.section || ''}`;
        document.getElementById("welcome-name").innerText = p.full_name || p.username;
        
        // Profile section
        document.getElementById("profile-name").innerText = p.full_name || '-';
        document.getElementById("profile-roll").innerText = p.roll_number || '-';
        document.getElementById("profile-class").innerText = `${p.class_name || '-'} ${p.section || ''}`;
        document.getElementById("profile-email").innerText = p.email || '-';
        document.getElementById("profile-phone").innerText = p.phone || '-';
        document.getElementById("profile-dob").innerText = p.date_of_birth || '-';
        document.getElementById("profile-gender").innerText = p.gender ? p.gender.charAt(0).toUpperCase() + p.gender.slice(1) : '-';
        document.getElementById("profile-address").innerText = p.address || '-';
      }
    });
}

// --- Dashboard Stats ---
function loadDashboardStats() {
  const formData = new FormData();
  formData.append("action", "get_stats");

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.stats) {
        document.getElementById("stat-attendance").innerText = data.stats.attendance + '%';
        document.getElementById("stat-avg-grade").innerText = data.stats.avg_grade;
        document.getElementById("stat-pending-fees").innerText = 'ETB ' + data.stats.pending_fees;
        document.getElementById("stat-subjects").innerText = data.stats.subjects;
      }
    });
}

// --- Results ---
function loadResults() {
  const formData = new FormData();
  formData.append("action", "get_results");

  cachedFetch(HANDLER_URL, formData, 'student_results', (data) => {
    if (data && data.success && data.results) {
      renderResults(data.results);
      renderRecentResults(data.results.slice(0, 5));
    }
  });
}

function renderResults(results) {
  const tbody = document.getElementById("all-results-tbody");
  
  if (results.length === 0) {
    tbody.innerHTML = '<tr><td colspan="7">No results available yet.</td></tr>';
    return;
  }
  
  tbody.innerHTML = results.map((r) => {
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

function renderRecentResults(results) {
  const tbody = document.getElementById("recent-results-tbody");
  
  if (results.length === 0) {
    tbody.innerHTML = '<tr><td colspan="4">No recent results.</td></tr>';
    return;
  }
  
  tbody.innerHTML = results.map((r) => {
    const gradeClass = getGradeClass(r.grade);
    return `
      <tr>
        <td>${r.subject_name}</td>
        <td>${r.exam_name}</td>
        <td>${r.marks_obtained}/${r.total_marks}</td>
        <td><span class="grade-badge ${gradeClass}">${r.grade}</span></td>
      </tr>
    `;
  }).join("");
}

function getGradeClass(grade) {
  if (grade.startsWith('A')) return 'grade-A';
  if (grade.startsWith('B')) return 'grade-B';
  if (grade.startsWith('C')) return 'grade-C';
  if (grade.startsWith('D')) return 'grade-D';
  return 'grade-F';
}

function loadSubjects() {
  const formData = new FormData();
  formData.append("action", "get_subjects");

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.subjects) {
        const select = document.getElementById("result-subject-filter");
        select.innerHTML = '<option value="">All Subjects</option>';
        data.subjects.forEach((s) => {
          select.innerHTML += `<option value="${s.id}">${s.subject_name}</option>`;
        });
      }
    });
}

window.filterResults = function() {
  const subjectId = document.getElementById("result-subject-filter").value;
  
  const formData = new FormData();
  formData.append("action", "get_results");
  if (subjectId) formData.append("subject_id", subjectId);

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success) renderResults(data.results);
    });
};

// --- Attendance ---
window.loadAttendance = function() {
  const month = document.getElementById("attendance-month").value;
  const year = document.getElementById("attendance-year").value;
  
  const formData = new FormData();
  formData.append("action", "get_attendance");
  formData.append("month", month);
  formData.append("year", year);
  const cacheKey = `student_attendance_${month}_${year}`;
  cachedFetch(HANDLER_URL, formData, cacheKey, (data) => {
    if (data && data.success) {
      document.getElementById("total-days").innerText = data.stats.total;
      document.getElementById("present-count").innerText = data.stats.present;
      document.getElementById("absent-count").innerText = data.stats.absent;
      document.getElementById("attendance-rate").innerText = data.stats.rate + '%';
      document.getElementById("present-days").innerText = data.stats.present;
      document.getElementById("absent-days").innerText = data.stats.absent;
      const tbody = document.getElementById("attendance-tbody");
      if (!data.attendance || data.attendance.length === 0) {
        tbody.innerHTML = '<tr><td colspan="4">No attendance records for this month.</td></tr>';
        return;
      }
      tbody.innerHTML = data.attendance.map((a) => {
        const date = new Date(a.date);
        const dayName = date.toLocaleDateString('en-US', { weekday: 'long' });
        const statusClass = a.status === 'present' || a.status === 'late' ? 'attendance-present' : 'attendance-absent';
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

// --- Timetable ---
function loadTimetable() {
  const formData = new FormData();
  formData.append("action", "get_timetable");

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      const tbody = document.getElementById("timetable-tbody");
      const scheduleList = document.getElementById("today-schedule");
      
      if (data.success && data.timetable) {
        if (data.timetable.length === 0) {
          tbody.innerHTML = '<tr><td colspan="5">No timetable available.</td></tr>';
          scheduleList.innerHTML = '<li>No schedule available.</li>';
          return;
        }
        
        tbody.innerHTML = data.timetable.map((t) => `
          <tr>
            <td>${t.day_of_week}</td>
            <td>${t.start_time} - ${t.end_time}</td>
            <td>${t.subject_name}</td>
            <td>${t.teacher_name}</td>
            <td>${t.room_number || '-'}</td>
          </tr>
        `).join("");

        // Today's schedule
        const today = new Date().toLocaleDateString('en-US', { weekday: 'long' });
        const todayClasses = data.timetable.filter((t) => t.day_of_week === today);
        
        if (todayClasses.length > 0) {
          scheduleList.innerHTML = todayClasses.map((t) => 
            `<li><span>${t.start_time}</span> - ${t.subject_name} (${t.teacher_name})</li>`
          ).join("");
        } else {
          scheduleList.innerHTML = '<li>No classes today.</li>';
        }
      }
    });
}

// --- Fees ---
function loadFees() {
  const formData = new FormData();
  formData.append("action", "get_fees");

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success) {
        // Totals
        document.getElementById("total-fees").innerText = 'ETB ' + data.totals.total;
        document.getElementById("total-paid").innerText = 'ETB ' + data.totals.paid;
        document.getElementById("total-pending").innerText = 'ETB ' + data.totals.pending;
        
        // Payments table
        const tbody = document.getElementById("fees-tbody");
        if (data.payments.length === 0) {
          tbody.innerHTML = '<tr><td colspan="6">No payment records.</td></tr>';
          return;
        }
        
        tbody.innerHTML = data.payments.map((p) => {
          const statusClass = p.status === 'verified' ? 'fee-paid' : (p.status === 'pending' ? 'fee-pending' : 'fee-overdue');
          return `
            <tr>
              <td>${p.fee_type.charAt(0).toUpperCase() + p.fee_type.slice(1)}</td>
              <td>ETB ${p.amount_paid}</td>
              <td>${p.payment_date}</td>
              <td>${p.payment_method}</td>
              <td class="${statusClass}">${p.status.charAt(0).toUpperCase() + p.status.slice(1)}</td>
              <td>${p.receipt_number || '-'}</td>
            </tr>
          `;
        }).join("");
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
          <div class="notice-item" style="border-bottom: 1px solid #eee; padding: 15px 0;">
            <h4>${n.title}</h4>
            <p>${n.content}</p>
            <small>Posted on ${new Date(n.publish_date).toLocaleDateString()}</small>
          </div>
        `).join("");

        recentNotices.innerHTML = data.notices.slice(0, 3).map((n) => 
          `<li><strong>${n.title}</strong> - ${n.content.substring(0, 50)}...</li>`
        ).join("");
      }
    });
}

// --- Change Password ---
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
