const ScreenForgotPassword = {
  identifier: '',

  mount(container) {
    this.identifier = localStorage.getItem('gemdata_reset_identifier') || '';
    const hasPending = this.identifier !== '';

    container.innerHTML = `
      <div class="screen-view" style="display: flex; flex-direction: column; justify-content: center; min-height: 100vh; padding: 24px;">
        <div style="margin-bottom: 20px;">
          <a href="#/login" style="display: inline-flex; align-items: center; gap: 6px; color: var(--color-text-muted); font-size: 0.9rem; font-weight: 600; text-decoration: none;">
            <svg style="width: 18px; height: 18px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            Back to Sign In
          </a>
        </div>

        <div style="text-align: center; margin-bottom: 28px;">
          <h1 style="font-size: 1.9rem; font-weight: 900; color: var(--color-primary); letter-spacing: -0.75px;">Forgot Password</h1>
          <p id="forgot-subtitle" style="color: var(--color-text-muted); font-size: 0.92rem; font-weight: 500; margin-top: 6px;">
            ${hasPending
              ? 'Enter the 6-digit verification code sent to your registered email.'
              : 'Enter your registered email or phone number to receive a 6-digit reset code.'}
          </p>
        </div>

        <div id="forgot-feedback"></div>

        <form id="forgot-request-form" style="display: ${hasPending ? 'none' : 'flex'}; flex-direction: column; gap: 16px;">
          <div class="form-group">
            <label class="form-label" for="forgot-identifier">Email or Phone Number</label>
            <input class="form-control" type="text" id="forgot-identifier" required placeholder="name@domain.com or 080..." autocomplete="username" value="${App.escapeHtml(this.identifier)}">
          </div>
          <button class="btn-primary" type="submit" id="forgot-request-btn">Send Reset Code</button>
          <button type="button" id="forgot-have-code-btn" style="background: none; border: 0; color: var(--color-primary); font-size: 0.88rem; font-weight: 700; cursor: pointer; padding: 6px;">
            Already have a reset code? Enter it
          </button>
        </form>

        <form id="forgot-otp-form" style="display: ${hasPending ? 'flex' : 'none'}; flex-direction: column; gap: 16px;">
          <div class="form-group">
            <label class="form-label" for="forgot-otp-identifier">Email or Phone Number</label>
            <input class="form-control" type="text" id="forgot-otp-identifier" required placeholder="name@domain.com or 080..." autocomplete="username" value="${App.escapeHtml(this.identifier)}">
          </div>
          <div class="form-group">
            <label class="form-label" for="forgot-otp">6-Digit Reset Code</label>
            <input class="form-control" type="text" id="forgot-otp" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required placeholder="000000" autocomplete="one-time-code" style="text-align: center; font-size: 1.35rem; letter-spacing: 6px; font-weight: 700;">
          </div>
          <button class="btn-primary" type="submit" id="forgot-verify-btn">Verify Code</button>
          <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
            <button type="button" id="forgot-resend-btn" style="background: none; border: 0; color: var(--color-primary); font-size: 0.86rem; font-weight: 700; cursor: pointer; padding: 6px;">
              Resend Code
            </button>
            <button type="button" id="forgot-change-id-btn" style="background: none; border: 0; color: var(--color-text-muted); font-size: 0.86rem; font-weight: 600; cursor: pointer; padding: 6px;">
              Request New Code
            </button>
          </div>
        </form>
      </div>
    `;

    document.getElementById('forgot-request-form').addEventListener('submit', (e) => this.handleRequest(e));
    document.getElementById('forgot-otp-form').addEventListener('submit', (e) => this.handleVerify(e));
    document.getElementById('forgot-resend-btn').addEventListener('click', () => this.handleResend());
    document.getElementById('forgot-have-code-btn').addEventListener('click', () => this.showOtpStep(document.getElementById('forgot-identifier').value.trim()));
    document.getElementById('forgot-change-id-btn').addEventListener('click', () => this.showRequestStep());
  },

  showOtpStep(identifier) {
    if (identifier) {
      this.identifier = identifier;
      localStorage.setItem('gemdata_reset_identifier', identifier);
    }
    const otpIdInput = document.getElementById('forgot-otp-identifier');
    if (otpIdInput && this.identifier) {
      otpIdInput.value = this.identifier;
    }
    document.getElementById('forgot-request-form').style.display = 'none';
    document.getElementById('forgot-otp-form').style.display = 'flex';
    document.getElementById('forgot-subtitle').textContent = 'Enter the 6-digit verification code sent to your registered email.';
    document.getElementById(this.identifier ? 'forgot-otp' : 'forgot-otp-identifier').focus();
  },

  showRequestStep() {
    localStorage.removeItem('gemdata_reset_identifier');
    document.getElementById('forgot-feedback').innerHTML = '';
    document.getElementById('forgot-otp-form').style.display = 'none';
    document.getElementById('forgot-request-form').style.display = 'flex';
    document.getElementById('forgot-subtitle').textContent = 'Enter your registered email or phone number to receive a 6-digit reset code.';
    document.getElementById('forgot-identifier').focus();
  },

  async handleRequest(e) {
    e.preventDefault();
    const feedback = document.getElementById('forgot-feedback');
    const btn = document.getElementById('forgot-request-btn');
    const identifier = document.getElementById('forgot-identifier').value.trim();

    feedback.innerHTML = '';
    btn.disabled = true;
    btn.textContent = 'Sending Code...';

    const result = await Api.post('/auth/forgot-password.php', { identifier });
    btn.disabled = false;
    btn.textContent = 'Send Reset Code';

    if (result.success) {
      feedback.innerHTML = `<div class="alert alert-success" role="status">${App.escapeHtml(result.message)}</div>`;
      this.showOtpStep(identifier);
    } else {
      feedback.innerHTML = `<div class="alert alert-danger" role="alert">${App.escapeHtml(result.message || 'Unable to process request.')}</div>`;
    }
  },

  async handleResend() {
    const feedback = document.getElementById('forgot-feedback');
    const resendBtn = document.getElementById('forgot-resend-btn');
    const identifier = document.getElementById('forgot-otp-identifier').value.trim() || this.identifier;
    if (!identifier) {
      feedback.innerHTML = '<div class="alert alert-danger" role="alert">Please enter your email or phone number first.</div>';
      return;
    }

    this.identifier = identifier;
    localStorage.setItem('gemdata_reset_identifier', identifier);
    resendBtn.disabled = true;
    resendBtn.textContent = 'Resending...';
    const result = await Api.post('/auth/forgot-password.php', { identifier });
    resendBtn.disabled = false;
    resendBtn.textContent = 'Resend Code';

    if (result.success) {
      feedback.innerHTML = `<div class="alert alert-success" role="status">${App.escapeHtml(result.message)}</div>`;
    } else {
      feedback.innerHTML = `<div class="alert alert-danger" role="alert">${App.escapeHtml(result.message || 'Please wait before requesting another code.')}</div>`;
    }
  },

  async handleVerify(e) {
    e.preventDefault();
    const feedback = document.getElementById('forgot-feedback');
    const btn = document.getElementById('forgot-verify-btn');
    const identifier = document.getElementById('forgot-otp-identifier').value.trim() || this.identifier;
    const otp = document.getElementById('forgot-otp').value.trim();

    feedback.innerHTML = '';
    btn.disabled = true;
    btn.textContent = 'Verifying Code...';

    const result = await Api.post('/auth/verify-reset-otp.php', {
      identifier,
      otp,
    });

    btn.disabled = false;
    btn.textContent = 'Verify Code';

    if (result.success && result.data?.reset_id && result.data?.reset_token) {
      localStorage.removeItem('gemdata_reset_identifier');
      const qs = `reset_id=${encodeURIComponent(result.data.reset_id)}&reset_token=${encodeURIComponent(result.data.reset_token)}`;
      Router.navigate(`#/reset-password?${qs}`);
    } else {
      feedback.innerHTML = `<div class="alert alert-danger" role="alert">${App.escapeHtml(result.message || 'Invalid or expired verification code.')}</div>`;
    }
  }
};

window.ScreenForgotPassword = ScreenForgotPassword;
