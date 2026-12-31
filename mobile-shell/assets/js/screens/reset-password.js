const ScreenResetPassword = {
  resetId: '',
  resetToken: '',

  mount(container, params) {
    this.resetId = params.reset_id || '';
    this.resetToken = params.reset_token || '';

    if (!this.resetId || !this.resetToken) {
      Router.navigate('#/forgot-password');
      return;
    }

    container.innerHTML = `
      <div class="screen-view" style="display: flex; flex-direction: column; justify-content: center; min-height: 100vh; padding: 24px;">
        <div style="text-align: center; margin-bottom: 28px;">
          <h1 style="font-size: 1.9rem; font-weight: 900; color: var(--color-primary); letter-spacing: -0.75px;">Set New Password</h1>
          <p style="color: var(--color-text-muted); font-size: 0.92rem; font-weight: 500; margin-top: 6px;">
            Choose a strong password to secure your GemData account.
          </p>
        </div>

        <div id="reset-feedback"></div>

        <form id="reset-password-form" style="display: flex; flex-direction: column; gap: 16px;">
          <div class="form-group">
            <label class="form-label" for="reset-new-password">New Password</label>
            <input class="form-control" type="password" id="reset-new-password" required minlength="8" placeholder="Minimum 8 characters" autocomplete="new-password">
          </div>

          <div class="form-group">
            <label class="form-label" for="reset-confirm-password">Confirm Password</label>
            <input class="form-control" type="password" id="reset-confirm-password" required minlength="8" placeholder="Re-enter new password" autocomplete="new-password">
          </div>

          <div id="reset-strength-box" style="background: var(--color-surface-soft); border: 1px solid var(--color-border); border-radius: var(--radius-md); padding: 12px; font-size: 0.8rem; color: var(--color-text-muted); display: flex; flex-direction: column; gap: 4px;">
            <span id="rule-len">• At least 8 characters</span>
            <span id="rule-upper">• At least 1 uppercase letter</span>
            <span id="rule-lower">• At least 1 lowercase letter</span>
            <span id="rule-num">• At least 1 number</span>
          </div>

          <button class="btn-primary" type="submit" id="reset-submit-btn">Reset Password</button>
        </form>
      </div>
    `;

    const pwInput = document.getElementById('reset-new-password');
    pwInput.addEventListener('input', () => this.updateStrengthHints(pwInput.value));
    document.getElementById('reset-password-form').addEventListener('submit', (e) => this.handleSubmit(e));
  },

  updateStrengthHints(password) {
    const rules = [
      ['rule-len', password.length >= 8],
      ['rule-upper', /[A-Z]/.test(password)],
      ['rule-lower', /[a-z]/.test(password)],
      ['rule-num', /\d/.test(password)],
    ];
    rules.forEach(([id, ok]) => {
      const el = document.getElementById(id);
      if (!el) return;
      el.style.color = ok ? 'var(--color-success)' : 'var(--color-text-muted)';
      el.style.fontWeight = ok ? '700' : '500';
    });
  },

  validateStrength(password) {
    if (password.length < 8) return 'Password must be at least 8 characters long.';
    if (!/[A-Z]/.test(password) || !/[a-z]/.test(password) || !/\d/.test(password)) {
      return 'Password must include uppercase, lowercase, and at least one number.';
    }
    return null;
  },

  async handleSubmit(e) {
    e.preventDefault();
    const feedback = document.getElementById('reset-feedback');
    const btn = document.getElementById('reset-submit-btn');
    const newPassword = document.getElementById('reset-new-password').value;
    const confirmPassword = document.getElementById('reset-confirm-password').value;

    const strengthError = this.validateStrength(newPassword);
    if (strengthError) {
      feedback.innerHTML = `<div class="alert alert-danger" role="alert">${App.escapeHtml(strengthError)}</div>`;
      return;
    }
    if (newPassword !== confirmPassword) {
      feedback.innerHTML = '<div class="alert alert-danger" role="alert">New password and confirmation do not match.</div>';
      return;
    }

    feedback.innerHTML = '';
    btn.disabled = true;
    btn.textContent = 'Updating Password...';

    const result = await Api.post('/auth/reset-password.php', {
      reset_id: Number(this.resetId),
      reset_token: this.resetToken,
      new_password: newPassword,
      confirm_password: confirmPassword,
    });

    btn.disabled = false;
    btn.textContent = 'Reset Password';

    if (result.success) {
      localStorage.removeItem('gemdata_refresh_token');
      localStorage.removeItem('gemdata_user_cache');
      localStorage.removeItem('gemdata_dashboard_cache');
      localStorage.removeItem('gemdata_known_user');
      if (window.BiometricsEngine) {
        await BiometricsEngine.disable();
      } else {
        localStorage.removeItem('gemdata_biometric_enabled');
      }
      Router.navigate('#/login?reset=1');
    } else {
      feedback.innerHTML = `<div class="alert alert-danger" role="alert">${App.escapeHtml(result.message || 'Unable to reset password.')}</div>`;
    }
  }
};

window.ScreenResetPassword = ScreenResetPassword;
