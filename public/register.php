<?php
$pageTitle = "Register - Khrua Khun Maem PayTrack";
include_once __DIR__ . '/../app/views/layouts/header.php';
?>

<body class="bg-light">

  <div class="container d-flex justify-content-center align-items-center" style="min-height: 100vh;">
    <div class="card shadow-sm p-4" style="max-width: 400px; width: 100%;">
      <h3 class="text-center mb-4">Register New Account</h3>

      <?php if (isset($_GET['error'])): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($_GET['error']) ?></div>
      <?php endif; ?>

      <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success">
          Registration successful. Please <a href="login.php">log in</a>.
        </div>
      <?php endif; ?>

      <form method="post" action="register_process.php" novalidate id="registerForm">
        <div class="mb-3">
          <label for="username" class="form-label">Username</label>
          <input
            type="text"
            class="form-control"
            id="username"
            name="username"
            placeholder="Enter username"
            required
            pattern="^[a-zA-Z0-9_]{3,20}$"
            title="3-20 characters; letters, numbers, and underscores only"
          />
          <div class="invalid-feedback">
            Please enter a valid username (3-20 characters, letters/numbers/underscores).
          </div>
        </div>

        <div class="mb-3">
          <label for="email" class="form-label">Email address</label>
          <input
            type="email"
            class="form-control"
            id="email"
            name="email"
            placeholder="Enter email"
            required
          />
          <div class="invalid-feedback">
            Please enter a valid email address.
          </div>
        </div>

        <div class="mb-3 position-relative">
          <label for="password" class="form-label">Password</label>
          <div class="input-group">
            <input
              type="password"
              class="form-control"
              id="password"
              name="password"
              placeholder="Enter password"
              required
              minlength="6"
            />
            <button type="button" class="btn btn-outline-secondary" id="togglePassword" aria-label="Toggle password visibility">
              Show
            </button>
          </div>
          <div class="invalid-feedback">
            Password must be at least 6 characters.
          </div>
        </div>

        <div class="mb-3 position-relative">
          <label for="password_confirm" class="form-label">Confirm Password</label>
          <div class="input-group">
            <input
              type="password"
              class="form-control"
              id="password_confirm"
              name="password_confirm"
              placeholder="Confirm password"
              required
            />
            <button type="button" class="btn btn-outline-secondary" id="toggleConfirmPassword" aria-label="Toggle confirm password visibility">
              Show
            </button>
          </div>
          <div class="invalid-feedback" id="password-match-error" style="display:none;">
            Passwords do not match.
          </div>
        </div>

        <button type="submit" class="btn btn-success w-100">Register</button>
      </form>

      <hr class="my-4" />
      <div class="text-center">
        Already have an account? <a href="login.php">Login here</a>
      </div>
    </div>
  </div>

  <script>
    // Password toggle buttons
    document.getElementById('togglePassword').addEventListener('click', function () {
      const passInput = document.getElementById('password');
      const type = passInput.type === 'password' ? 'text' : 'password';
      passInput.type = type;
      this.textContent = type === 'password' ? 'Show' : 'Hide';
    });

    document.getElementById('toggleConfirmPassword').addEventListener('click', function () {
      const passConfirmInput = document.getElementById('password_confirm');
      const type = passConfirmInput.type === 'password' ? 'text' : 'password';
      passConfirmInput.type = type;
      this.textContent = type === 'password' ? 'Show' : 'Hide';
    });

    // Form validation including password match check
    document.getElementById('registerForm').addEventListener('submit', function (e) {
      const password = document.getElementById('password');
      const confirm = document.getElementById('password_confirm');
      const passwordMatchError = document.getElementById('password-match-error');

      // Reset previous error
      passwordMatchError.style.display = 'none';

      // Check if passwords match
      if (password.value !== confirm.value) {
        e.preventDefault();
        passwordMatchError.style.display = 'block';
        confirm.classList.add('is-invalid');
        confirm.focus();
      } else {
        confirm.classList.remove('is-invalid');
      }
    });
  </script>
</body>

<?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>