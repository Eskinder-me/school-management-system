// Teacher Dashboard Script
document.addEventListener("DOMContentLoaded", initTeacherDashboard);

const HANDLER_URL = "teacher_handler.php";
const MESSAGE_AREA = document.getElementById("teacher-message");

// Caching helper to quickly render last-known data then refresh
function cachedFetch(url, formData, cacheKey, onSuccess) {
  try {
    const cached = localStorage.getItem(cacheKey);
    if (cached) onSuccess(JSON.parse(cached));
  } catch (e) { console.warn('cache read error', cacheKey, e); }

  fetch(url, { method: 'POST', body: formData })
    .then((r) => r.json())
    .then((data) => { try { localStorage.setItem(cacheKey, JSON.stringify(data)); } catch (e) {} onSuccess(data); })
    .catch((err) => console.error('Fetch error', cacheKey, err));
}

function initTeacherDashboard() {
  console.log("Teacher Dashboard initializing...");
  
  setupNavigation();
  // restore last active teacher panel to avoid default loading state on refresh
  try {
    const saved = localStorage.getItem('teacherActivePanel');
    if (saved) {
      document.querySelectorAll('.nav-item').forEach((i) => i.classList.remove('active'));
      document.querySelectorAll('.content-panel').forEach((p) => p.classList.remove('active'));
      const nav = document.querySelector(`.nav-item[data-target="${saved}"]`);
      if (nav) { nav.classList.add('active'); document.getElementById(saved)?.classList.add('active'); }
    }
  } catch (e) { console.warn('Could not restore teacher panel', e); }
  loadProfile();
  loadDashboardStats();
  loadMyClasses();
  loadMyExams();
  loadNotices();
  loadTimetable();
  
  // Set today's date for attendance
  document.getElementById("attendance-date").valueAsDate = new Date();
  
  // Form handlers
  document.getElementById("create-exam-form")?.addEventListener("submit", handleCreateExam);
  document.getElementById("profile-form")?.addEventListener("submit", handleUpdateProfile);
  document.getElementById("password-form")?.addEventListener("submit", handleChangePassword);
  
  console.log("Teacher Dashboard ready.");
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
        try { localStorage.setItem('teacherActivePanel', targetId); } catch (e) {}
      }
    });
  });
}

window.switchPanel = function(panelId) {
  document.querySelectorAll(".nav-item").forEach((i) => i.classList.remove("active"));
  document.querySelectorAll(".content-panel").forEach((p) => p.classList.remove("active"));
  document.querySelector(`[data-target="${panelId}"]`)?.classList.add("active");
  document.getElementById(panelId)?.classList.add("active");
};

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
        document.getElementById("teacher-name").innerText = p.full_name || p.username;
        document.getElementById("teacher-id").innerText = `ID: T${p.id || '000'}`;
        document.getElementById("welcome-name").innerText = p.full_name || p.username;
        
        // Fill profile form
        document.getElementById("profile-name").value = p.full_name || '';
        document.getElementById("profile-phone").value = p.phone || '';
        document.getElementById("profile-qualification").value = p.qualification || '';
        document.getElementById("profile-address").value = p.address || '';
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
        document.getElementById("stat-classes").innerText = data.stats.classes || 0;
        document.getElementById("stat-students").innerText = data.stats.students || 0;
        document.getElementById("stat-pending-results").innerText = data.stats.pending_results || 0;
        document.getElementById("stat-today-classes").innerText = data.stats.today_classes || 0;
      }
    });
}

// --- Load My Classes ---
function loadMyClasses() {
  const formData = new FormData();
  formData.append("action", "get_my_classes");

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.classes) {
        const selects = [
          document.getElementById("view-class-select"),
          document.getElementById("attendance-class-select"),
          document.getElementById("exam-class-select")
        ];
        
        selects.forEach((select) => {
          if (!select) return;
          select.innerHTML = '<option value="">-- Select Class --</option>';
          data.classes.forEach((cls) => {
            select.innerHTML += `<option value="${cls.id}">${cls.class_name} - ${cls.section}</option>`;
          });
        });
      }
    });
}

// --- Load Class Students ---
window.loadClassStudents = function() {
  const classId = document.getElementById("view-class-select").value;
  const tbody = document.getElementById("class-students-tbody");
  
  if (!classId) {
    tbody.innerHTML = '<tr><td colspan="4">Select a class to view students</td></tr>';
    return;
  }

  const formData = new FormData();
  formData.append("action", "get_class_students");
  formData.append("class_id", classId);

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.students) {
        if (data.students.length === 0) {
          tbody.innerHTML = '<tr><td colspan="4">No students in this class</td></tr>';
          return;
        }
        
        tbody.innerHTML = data.students.map((s) => `
          <tr>
            <td>${s.roll_number || '-'}</td>
            <td>${s.full_name}</td>
            <td>${s.email}</td>
            <td>${s.phone || '-'}</td>
          </tr>
        `).join("");
      }
    });
};

// --- Attendance ---
window.loadAttendanceStudents = function() {
  const classId = document.getElementById("attendance-class-select").value;
  const tbody = document.getElementById("attendance-tbody");
  
  if (!classId) {
    tbody.innerHTML = '<tr><td colspan="5">Select a class to take attendance</td></tr>';
    return;
  }

  const formData = new FormData();
  formData.append("action", "get_class_students");
  formData.append("class_id", classId);

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.students) {
        if (data.students.length === 0) {
          tbody.innerHTML = '<tr><td colspan="5">No students in this class</td></tr>';
          return;
        }
        
        tbody.innerHTML = data.students.map((s) => `
          <tr data-student-id="${s.id}">
            <td>${s.full_name}</td>
            <td><input type="radio" name="att_${s.id}" value="present" checked /></td>
            <td><input type="radio" name="att_${s.id}" value="absent" /></td>
            <td><input type="radio" name="att_${s.id}" value="late" /></td>
            <td><input type="radio" name="att_${s.id}" value="excused" /></td>
          </tr>
        `).join("");
      }
    });
};

window.saveAttendance = function() {
  const classId = document.getElementById("attendance-class-select").value;
  const date = document.getElementById("attendance-date").value;
  
  if (!classId || !date) {
    displayMessage("Please select class and date.", "error");
    return;
  }

  const rows = document.querySelectorAll("#attendance-tbody tr[data-student-id]");
  const attendance = [];
  
  rows.forEach((row) => {
    const studentId = row.dataset.studentId;
    const status = row.querySelector(`input[name="att_${studentId}"]:checked`)?.value || 'present';
    attendance.push({ student_id: studentId, status: status });
  });

  const formData = new FormData();
  formData.append("action", "save_attendance");
  formData.append("class_id", classId);
  formData.append("date", date);
  formData.append("attendance", JSON.stringify(attendance));

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
    });
};

// --- Exams & Results ---
function loadMyExams() {
  const formData = new FormData();
  formData.append("action", "get_my_exams");
  cachedFetch(HANDLER_URL, formData, 'teacher_exams', (data) => {
    if (data && data.success && data.exams) {
      const select = document.getElementById("marks-exam-select");
      if (select) {
        select.innerHTML = '<option value="">-- Select Exam --</option>';
        data.exams.forEach((exam) => {
          select.innerHTML += `<option value="${exam.id}" data-class="${exam.class_id}" data-total="${exam.total_marks}">
            ${exam.exam_name} - ${exam.subject_name} (${exam.class_name} ${exam.section})
          </option>`;
        });
      }
    }
  });
}

function handleCreateExam(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  formData.append("action", "create_exam");

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
      if (data.success) {
        event.target.reset();
        loadMyExams();
      }
    });
}

// Load subjects when class is selected for exam
document.getElementById("exam-class-select")?.addEventListener("change", function() {
  const classId = this.value;
  const subjectSelect = document.getElementById("exam-subject-select");
  
  if (!classId) {
    subjectSelect.innerHTML = '<option value="">-- Select Subject --</option>';
    return;
  }

  const formData = new FormData();
  formData.append("action", "get_my_subjects");
  formData.append("class_id", classId);

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.subjects) {
        subjectSelect.innerHTML = '<option value="">-- Select Subject --</option>';
        data.subjects.forEach((s) => {
          subjectSelect.innerHTML += `<option value="${s.id}">${s.subject_name}</option>`;
        });
      }
    });
});

window.loadExamStudents = function() {
  const select = document.getElementById("marks-exam-select");
  const examId = select.value;
  const tbody = document.getElementById("marks-entry-tbody");
  
  if (!examId) {
    tbody.innerHTML = '<tr><td colspan="3">Select an exam to enter marks</td></tr>';
    return;
  }

  const option = select.options[select.selectedIndex];
  const classId = option.dataset.class;
  const totalMarks = option.dataset.total || 100;

  const formData = new FormData();
  formData.append("action", "get_class_students");
  formData.append("class_id", classId);

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.students) {
        if (data.students.length === 0) {
          tbody.innerHTML = '<tr><td colspan="3">No students in this class</td></tr>';
          return;
        }
        
        tbody.innerHTML = data.students.map((s) => `
          <tr data-student-id="${s.id}">
            <td>${s.full_name}</td>
            <td><input type="number" class="marks-input" min="0" max="${totalMarks}" placeholder="0-${totalMarks}" /></td>
            <td class="grade-cell">-</td>
          </tr>
        `).join("");

        // Add grade calculation on input
        document.querySelectorAll(".marks-input").forEach((input) => {
          input.addEventListener("input", function() {
            const marks = parseFloat(this.value) || 0;
            const percentage = (marks / totalMarks) * 100;
            const gradeCell = this.closest("tr").querySelector(".grade-cell");
            gradeCell.innerText = calculateGrade(percentage);
          });
        });
      }
    });
};

function calculateGrade(percentage) {
  if (percentage >= 90) return 'A+';
  if (percentage >= 80) return 'A';
  if (percentage >= 70) return 'B+';
  if (percentage >= 60) return 'B';
  if (percentage >= 50) return 'C';
  if (percentage >= 40) return 'D';
  return 'F';
}

window.submitMarks = function() {
  const examId = document.getElementById("marks-exam-select").value;
  
  if (!examId) {
    displayMessage("Please select an exam.", "error");
    return;
  }

  const rows = document.querySelectorAll("#marks-entry-tbody tr[data-student-id]");
  const marks = [];
  
  rows.forEach((row) => {
    const studentId = row.dataset.studentId;
    const marksValue = row.querySelector(".marks-input")?.value || 0;
    const grade = row.querySelector(".grade-cell")?.innerText || '-';
    marks.push({ student_id: studentId, marks: marksValue, grade: grade });
  });

  const formData = new FormData();
  formData.append("action", "submit_marks");
  formData.append("exam_id", examId);
  formData.append("marks", JSON.stringify(marks));

  fetch(HANDLER_URL, { method: "POST", body: formData })
    .then((r) => r.json())
    .then((data) => {
      displayMessage(data.message, data.success ? "success" : "error");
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
          tbody.innerHTML = '<tr><td colspan="5">No timetable assigned yet.</td></tr>';
          scheduleList.innerHTML = '<li>No classes scheduled.</li>';
          return;
        }
        
        tbody.innerHTML = data.timetable.map((t) => `
          <tr>
            <td>${t.day_of_week}</td>
            <td>${t.start_time} - ${t.end_time}</td>
            <td>${t.subject_name}</td>
            <td>${t.class_name} ${t.section}</td>
            <td>${t.room_number || '-'}</td>
          </tr>
        `).join("");

        // Today's schedule
        const today = new Date().toLocaleDateString('en-US', { weekday: 'long' });
        const todayClasses = data.timetable.filter((t) => t.day_of_week === today);
        
        if (todayClasses.length > 0) {
          scheduleList.innerHTML = todayClasses.map((t) => 
            `<li><span>${t.start_time}</span> - ${t.subject_name} (${t.class_name} ${t.section})</li>`
          ).join("");
        } else {
          scheduleList.innerHTML = '<li>No classes today.</li>';
        }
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
            <small>Posted by ${n.published_by_name} on ${new Date(n.publish_date).toLocaleDateString()}</small>
          </div>
        `).join("");

        recentNotices.innerHTML = data.notices.slice(0, 3).map((n) => 
          `<li><strong>${n.title}</strong> - ${n.content.substring(0, 50)}...</li>`
        ).join("");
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
