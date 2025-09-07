<?php
$pageTitle = "Login - Khrua Khun Maem PayTrack";
include_once __DIR__ . '/../app/views/layouts/header.php';
require_once __DIR__ . '/../config/database.php';
?>

<body class="bg-light">

  <div class="container d-flex justify-content-center align-items-center" style="min-height: 100vh;">
    <div class="card shadow-sm p-4" style="max-width: 400px; width: 100%;">
      <h3 class="text-center mb-4">Login to Khrua Khun Maem PayTrack</h3>

      <?php if (isset($_GET['error'])): ?>
        <div class="alert alert-danger">Invalid username or password.</div>
      <?php endif; ?>

      <?php if (isset($_GET['registered'])): ?>
        <div class="alert alert-success">Registration successful. Please log in.</div>
      <?php endif; ?>

      <form method="post" action="login_process.php" novalidate>
        <div class="mb-3">
          <label for="username" class="form-label">Username or Email</label>
          <input
            type="text"
            class="form-control"
            id="username"
            name="username"
            placeholder="Enter username or email"
            required
            autofocus
          />
          <div class="invalid-feedback">Please enter your username or email.</div>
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
            />
            <button
              type="button"
              class="btn btn-outline-secondary"
              id="togglePassword"
              aria-label="Toggle password visibility"
            >
              Show
            </button>
          </div>
          <div class="invalid-feedback">Please enter your password.</div>
        </div>

        <div class="form-check mb-3">
          <input class="form-check-input" type="checkbox" name="remember_me" id="remember_me" />
          <label class="form-check-label" for="remember_me">Remember Me</label>
        </div>

        <button type="submit" class="btn btn-primary w-100">Login</button>
      </form>

      <hr class="my-4" />
      <div class="text-center">
        <a href="register.php">Register as a member Khrua Khun Maem</a>
      </div>
    </div>
  </div>

    <script>
        // Bootstrap 5 form validation
        (() => {
            'use strict';
            const forms = document.querySelectorAll('form');
            Array.from(forms).forEach(form => {
                form.addEventListener('submit', event => {
                    if (!form.checkValidity()) {
                        event.preventDefault();
                        event.stopPropagation();
                    }
                    form.classList.add('was-validated');
                }, false);
            });
        })();

        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordField = document.getElementById('password');
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                this.textContent = 'Hide';
            } else {
                passwordField.type = 'password';
                this.textContent = 'Show';
            }
        });
    </script>

    <?php include_once __DIR__ . '/../app/views/layouts/footer.php'; ?>