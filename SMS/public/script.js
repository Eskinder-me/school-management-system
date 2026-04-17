// =====================================================
// PUBLIC SCRIPT - Login, Registration & Landing Page
// =====================================================

document.addEventListener("DOMContentLoaded", function () {
  // Update year in footer
  const yearEl = document.getElementById("year");
  if (yearEl) {
    yearEl.textContent = new Date().getFullYear();
  }

  // Initialize role fields if on registration page
  if (document.getElementById("role_select")) {
    showRoleFields();
    loadClassesForRegistration();
  }

  // Load dynamic data for landing page
  if (document.querySelector(".announcements-section")) {
    loadPublicNotices();
    loadPublicStats();
  }

  // Check if user is already logged in (session or remember token)
  checkSessionAndUpdateNav();
});

function checkSessionAndUpdateNav() {
  fetch('public_handler.php?action=check_session')
    .then(r => r.json())
    .then(data => {
      if (data.success && data.logged_in) {
        const navRight = document.querySelector('.nav-right');
        if (!navRight) return;
        // Replace login/register with dashboard link
        navRight.innerHTML = '';
        const role = data.user.role;
        let dashboardHref = 'login.html';
        if (role === 'admin') dashboardHref = '../admin/dashboard.html';
        else if (role === 'teacher') dashboardHref = '../teacher/dashboard.html';
        else if (role === 'student') dashboardHref = '../student/dashboard.html';
        else if (role === 'parent') dashboardHref = '../parent/dashboard.html';

        const dashLink = document.createElement('a');
        dashLink.className = 'btn btn-primary';
        dashLink.href = dashboardHref;
        dashLink.textContent = 'Go to Dashboard';
        navRight.appendChild(dashLink);

        const logoutLink = document.createElement('a');
        logoutLink.className = 'btn btn-secondary';
        logoutLink.href = 'logout.php';
        logoutLink.textContent = 'Logout';
        navRight.appendChild(logoutLink);
      }
    }).catch(e => console.log('Session check failed', e));
}

// =====================================================
// LOGIN LOGIC
// =====================================================
function handleLogin(event) {
  event.preventDefault();

  const username = document.getElementById("login_username").value.trim();
  const password = document.getElementById("login_password").value;
  const messageDiv = document.getElementById("login-message");

  // Show loading state
  messageDiv.style.display = "block";
  messageDiv.style.backgroundColor = "#e3f2fd";
  messageDiv.style.color = "#1565c0";
  messageDiv.innerText = "Logging in...";

  const formData = new FormData();
  formData.append("username", username);
  formData.append("password", password);

  fetch("login_handler.php", {
    method: "POST",
    body: formData,
  })
    .then((response) => {
      if (!response.ok) {
        throw new Error("Server returned status: " + response.status);
      }
      return response.text();
    })
    .then((text) => {
      // Try to parse JSON, handle PHP errors
      let data;
      try {
        data = JSON.parse(text);
      } catch (e) {
        console.error("Response was not JSON:", text);
        throw new Error("Server error. Check if database is connected.");
      }

      if (data.success) {
        messageDiv.style.backgroundColor = "#d4edda";
        messageDiv.style.color = "#155724";
        messageDiv.innerText = "Login successful! Redirecting...";

        // Redirect based on role
        setTimeout(() => {
          const role = data.role;
          switch (role) {
            case "admin":
              window.location.href = "../admin/dashboard.html";
              break;
            case "teacher":
              window.location.href = "../teacher/dashboard.html";
              break;
            case "student":
              window.location.href = "../student/dashboard.html";
              break;
            case "parent":
              window.location.href = "../parent/dashboard.html";
              break;
            default:
              messageDiv.innerText = "Unknown role. Contact admin.";
          }
        }, 800);
      } else {
        messageDiv.style.backgroundColor = "#f8d7da";
        messageDiv.style.color = "#721c24";
        messageDiv.innerText = data.message || "Login failed.";
      }
    })
    .catch((error) => {
      messageDiv.style.backgroundColor = "#f8d7da";
      messageDiv.style.color = "#721c24";
      messageDiv.innerHTML = `
        <strong>Connection Error!</strong><br>
        Make sure:<br>
        1. WAMP server is running (green icon)<br>
        2. Access via: <a href="http://localhost/SMS/public/login.html">http://localhost/SMS/public/login.html</a>
      `;
      console.error("Login Error:", error);
    });

  return false;
}

// =====================================================
// REGISTRATION LOGIC
// =====================================================
function showRoleFields() {
  const roleSelect = document.getElementById("role_select");
  if (!roleSelect) return;

  const role = roleSelect.value;
  const container = document.getElementById("role-fields-container");
  const allFields = document.querySelectorAll(".role-fields");

  // Hide all role fields first
  allFields.forEach((div) => (div.style.display = "none"));

  if (role) {
    container.style.display = "block";
    const targetFields = document.getElementById(`${role}-fields`);
    if (targetFields) {
      targetFields.style.display = "block";
      // If student role is selected, ensure classes are loaded
      if (role === 'student') {
        loadClassesForRegistration();
      }
    }
  } else {
    container.style.display = "none";
  }
}

function handleRegistration(event) {
  event.preventDefault();

  const messageDiv = document.getElementById("registration-message");
  const form = document.getElementById("registration-form");

  // Validate passwords match
  const password = document.getElementById("password").value;
  const confirmPassword = document.getElementById("confirm_password").value;
  const role = document.getElementById("role_select").value;

  if (password !== confirmPassword) {
    messageDiv.style.display = "block";
    messageDiv.style.backgroundColor = "#f8d7da";
    messageDiv.style.color = "#721c24";
    messageDiv.innerText = "Passwords do not match!";
    return false;
  }

  // Validate student-specific fields
  if (role === 'student') {
    const classId = document.getElementById("student-grade-select").value;
    if (!classId || classId === '') {
      messageDiv.style.display = "block";
      messageDiv.style.backgroundColor = "#f8d7da";
      messageDiv.style.color = "#721c24";
      messageDiv.innerText = "Please select a Grade/Class for student registration!";
      return false;
    }
  }

  // Show loading state
  messageDiv.style.display = "block";
  messageDiv.style.backgroundColor = "#e3f2fd";
  messageDiv.style.color = "#1565c0";
  messageDiv.innerText = "Submitting registration...";

  const formData = new FormData(form);

  fetch("register_handler.php", {
    method: "POST",
    body: formData,
  })
    .then((response) => {
      if (!response.ok) {
        throw new Error("Server returned status: " + response.status);
      }
      return response.text();
    })
    .then((text) => {
      let data;
      try {
        data = JSON.parse(text);
      } catch (e) {
        console.error("Response was not JSON:", text);
        throw new Error("Server error. Check database connection.");
      }

      if (data.success) {
        messageDiv.style.backgroundColor = "#d4edda";
        messageDiv.style.color = "#155724";
        messageDiv.innerHTML = `
          <strong>Registration Successful!</strong><br>
          ${data.message}<br>
          <a href="login.html">Go to Login</a>
        `;
        form.reset();
        showRoleFields();
      } else {
        messageDiv.style.backgroundColor = "#f8d7da";
        messageDiv.style.color = "#721c24";
        messageDiv.innerText = data.message || "Registration failed.";
      }
    })
    .catch((error) => {
      messageDiv.style.backgroundColor = "#f8d7da";
      messageDiv.style.color = "#721c24";
      messageDiv.innerHTML = `
        <strong>Connection Error!</strong><br>
        Make sure WAMP is running and access via localhost.
      `;
      console.error("Registration Error:", error);
    });

  return false;
}

// =====================================================
// LOAD CLASSES FOR REGISTRATION
// =====================================================
function loadClassesForRegistration() {
  const gradeSelect = document.getElementById("student-grade-select");
  if (!gradeSelect) return;

  gradeSelect.innerHTML = '<option value="">-- Loading Classes... --</option>';

  fetch("public_handler.php?action=get_classes")
    .then((r) => {
      if (!r.ok) throw new Error('Network response was not ok');
      return r.json();
    })
    .then((data) => {
      if (data.success && data.classes && data.classes.length > 0) {
        gradeSelect.innerHTML = '<option value="">-- Select Grade/Class --</option>';
        data.classes.forEach((cls) => {
          const displayName = `${cls.class_name}${cls.section ? ' - ' + cls.section : ''}`;
          gradeSelect.innerHTML += `<option value="${cls.id}">${displayName}</option>`;
        });
      } else {
        gradeSelect.innerHTML = '<option value="">-- No classes available --</option>';
        console.warn("No classes found for registration");
      }
    })
    .catch((e) => {
      console.error("Could not load classes:", e);
      gradeSelect.innerHTML = '<option value="">-- Error loading classes. Please refresh. --</option>';
    });
}

// =====================================================
// LANDING PAGE - Dynamic Data
// =====================================================
function loadPublicNotices() {
  fetch("public_handler.php?action=get_notices")
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.notices && data.notices.length > 0) {
        const slider = document.querySelector(".notice-slider");
        if (slider) {
          // Show full notice text (preserve line breaks)
          slider.innerHTML = data.notices
            .map((n) => `
            <div class="notice-item">
              <h3>${n.title}</h3>
              <p>${(n.content || '').replace(/\n/g, '<br>')}</p>
            </div>
          `)
            .join("");
        }
      }
    })
    .catch((e) => console.log("Could not load notices:", e));
}

function loadPublicStats() {
  fetch("public_handler.php?action=get_stats")
    .then((r) => r.json())
    .then((data) => {
      if (data.success && data.stats) {
        const counters = document.querySelectorAll(".counter");
        counters.forEach((counter) => {
          const target = counter.getAttribute("data-target");
          if (target === "2500" && data.stats.students) {
            counter.textContent = data.stats.students;
          } else if (target === "150" && data.stats.teachers) {
            counter.textContent = data.stats.teachers;
          }
        });
      }
    })
    .catch((e) => console.log("Could not load stats:", e));
}
