const ScreenLogin = {
  pinValue: '',
  pinBusy: false,
  lastParams: {},

  getKnownUser() {
    try {
      const raw = localStorage.getItem('gemdata_known_user');
      const parsed = raw ? JSON.parse(raw) : null;
      return parsed && parsed.email ? parsed : null;
    } catch (_) {
      return null;
    }
  },

  mount(container, params = {}) {
    this.lastParams = params;
    this.pinValue = '';
    this.pinBusy = false;

    const knownUser = this.getKnownUser();
    const forcePassword = params.mode === 'password';
    if (knownUser && knownUser.has_login_pin && !forcePassword) {
      this.renderPasscodeView(container, knownUser, params);
      return;
    }
    this.renderPasswordView(container, params, knownUser);
  },

  renderPasscodeView(container, knownUser, params = {}) {
    const firstName = String(knownUser.full_name || 'User').trim().split(/\s+/)[0] || 'User';
    const isBioEnabled = localStorage.getItem('gemdata_biometric_enabled') === '1';

    let noticeHtml = '';
    if (params.expired === '1') {
      noticeHtml = '<div style="color: var(--color-danger); font-size: 0.82rem; font-weight: 600; margin-top: 8px;">Session timed out. Enter passcode to continue.</div>';
    }

    const dots = Array.from({ length: 6 }, (_, i) => {
      const filled = i < this.pinValue.length;
      return `<span style="width: 14px; height: 14px; border-radius: 999px; border: 1.8px solid var(--color-primary); background: ${filled ? 'var(--color-primary)' : 'transparent'}; transition: background 0.15s;"></span>`;
    }).join('');

    const keys = ['1', '2', '3', '4', '5', '6', '7', '8', '9', 'bio', '0', 'back'];
    const padHtml = keys.map((k) => {
      if (k === 'bio') {
        return `<button type="button" id="passcode-bio-btn" aria-label="Biometric Sign In" style="height: 62px; border: 0; background: transparent; color: ${isBioEnabled ? 'var(--color-primary)' : 'var(--color-text-muted)'}; opacity: ${isBioEnabled ? '1' : '0.45'}; display: grid; place-items: center; cursor: pointer;">
          <svg style="width: 30px; height: 30px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 10a2 2 0 0 0-2 2c0 1.02-.1 2.51-.26 4"/>
            <path d="M14 13.12c0 2.38 0 6.38-1 8.88"/>
            <path d="M17.29 21.02c.12-.6.43-2.3.5-3.02"/>
            <path d="M2 12a10 10 0 0 1 18-6"/>
            <path d="M2 16h.01"/>
            <path d="M21.8 16c.2-2 .131-5.354 0-6"/>
            <path d="M5 19.5C5.5 18 6 15 6 12a6 6 0 0 1 .34-2"/>
            <path d="M8.65 22c.21-.66.45-1.32.57-2"/>
            <path d="M9 6.8a6 6 0 0 1 9 5.2v2"/>
          </svg>
        </button>`;
      }
      if (k === 'back') {
        return `<button type="button" id="passcode-back-btn" aria-label="Backspace" style="height: 62px; border: 0; background: transparent; color: var(--color-text); display: grid; place-items: center; cursor: pointer;">
          <svg style="width: 24px; height: 24px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2M3 12l6.414-6.414A2 2 0 0110.828 5H19a2 2 0 012 2v10a2 2 0 01-2 2h-8.172a2 2 0 01-1.414-.586L3 12z"/></svg>
        </button>`;
      }
      return `<button type="button" data-pin-digit="${k}" style="height: 62px; border: 0; border-radius: 14px; background: transparent; color: var(--color-text); font-size: 1.55rem; font-weight: 600; cursor: pointer;">${k}</button>`;
    }).join('');

    container.innerHTML = `
      <div class="screen-view" style="display: flex; flex-direction: column; justify-content: space-between; min-height: 100vh; padding: 36px 24px 28px; background: var(--color-surface);">
        <div style="text-align: center; margin-top: 28px;">
          <div style="font-size: 0.9rem; font-weight: 700; color: var(--color-primary);">Welcome back, ${App.escapeHtml(firstName)}</div>
          <div style="font-size: 1.15rem; font-weight: 700; color: var(--color-text-muted); margin-top: 8px;">Passcode</div>
          <div id="passcode-dots" style="display: flex; justify-content: center; gap: 14px; margin-top: 20px;">${dots}</div>
          ${noticeHtml}
          <div id="passcode-feedback" style="margin-top: 14px; min-height: 22px; font-size: 0.85rem; color: var(--color-danger); font-weight: 600;"></div>
        </div>

        <div>
          <div id="passcode-pad" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; max-width: 320px; width: 100%; margin: 0 auto;">
            ${padHtml}
          </div>
          <div style="display: flex; justify-content: center; gap: 20px; margin-top: 22px; font-size: 0.85rem;">
            <a id="passcode-use-password" href="#/login?mode=password" style="color: var(--color-primary); font-weight: 700; text-decoration: none;">Use Password</a>
            <a id="passcode-switch-account" href="#/login?mode=password" style="color: var(--color-text-muted); font-weight: 600; text-decoration: none;">Switch Account</a>
          </div>
        </div>
      </div>
    `;

    container.querySelectorAll('[data-pin-digit]').forEach((btn) => {
      btn.addEventListener('click', () => this.handlePinDigit(container, knownUser, btn.dataset.pinDigit));
    });
    document.getElementById('passcode-back-btn')?.addEventListener('click', () => {
      if (this.pinBusy || this.pinValue.length === 0) return;
      this.pinValue = this.pinValue.slice(0, -1);
      this.renderPasscodeView(container, knownUser, {});
    });
    document.getElementById('passcode-bio-btn')?.addEventListener('click', () => {
      if (!isBioEnabled) {
        const fb = document.getElementById('passcode-feedback');
        if (fb) fb.textContent = 'Enable Fingerprint / Face ID in Security Settings after signing in.';
        return;
      }
      this.handleBiometricPasscodeLogin(knownUser);
    });
    document.getElementById('passcode-use-password')?.addEventListener('click', (e) => {
      e.preventDefault();
      Router.navigate('#/login?mode=password');
    });
    document.getElementById('passcode-switch-account')?.addEventListener('click', async (e) => {
      e.preventDefault();
      localStorage.removeItem('gemdata_known_user');
      if (window.BiometricsEngine) await BiometricsEngine.disable();
      Router.navigate('#/login?mode=password');
    });
  },

  async handlePinDigit(container, knownUser, digit) {
    if (this.pinBusy || this.pinValue.length >= 6) return;
    this.pinValue += digit;
    this.renderPasscodeView(container, knownUser, {});

    if (this.pinValue.length < 6) return;

    this.pinBusy = true;
    const fb = document.getElementById('passcode-feedback');
    if (fb) {
      fb.style.color = 'var(--color-text-muted)';
      fb.textContent = 'Verifying passcode...';
    }

    let deviceId = localStorage.getItem('gemdata_device_id');
    if (!deviceId) {
      deviceId = 'dev_' + Math.random().toString(36).substring(2, 15);
      localStorage.setItem('gemdata_device_id', deviceId);
    }

    const result = await Api.post('/auth/login-pin.php', {
      email: knownUser.email,
      login_pin: this.pinValue,
      device_id: deviceId,
    });

    this.pinBusy = false;

    if (result.success) {
      localStorage.setItem('gemdata_refresh_token', result.data.refresh_token);
      localStorage.setItem('gemdata_user_cache', JSON.stringify(result.data.user));
      Router.navigate('#/dashboard');
      return;
    }

    this.pinValue = '';
    if (result.requires_password) {
      this.renderPasswordView(container, { message: result.message }, knownUser);
      return;
    }

    this.renderPasscodeView(container, knownUser, {});
    const errEl = document.getElementById('passcode-feedback');
    if (errEl) {
      errEl.style.color = 'var(--color-danger)';
      errEl.textContent = result.message || 'Incorrect passcode.';
    }
  },

  async handleBiometricPasscodeLogin(knownUser) {
    if (!window.BiometricsEngine) return;
    const creds = await BiometricsEngine.authenticate();
    if (!creds || !creds.email || !creds.password) return;

    const fb = document.getElementById('passcode-feedback');
    if (fb) {
      fb.style.color = 'var(--color-text-muted)';
      fb.textContent = 'Signing in...';
    }

    let deviceId = localStorage.getItem('gemdata_device_id') || 'unknown_device';
    const result = await Api.post('/auth/login.php', {
      email: creds.email,
      password: creds.password,
      device_id: deviceId,
    });

    if (result.success) {
      localStorage.setItem('gemdata_refresh_token', result.data.refresh_token);
      localStorage.setItem('gemdata_user_cache', JSON.stringify(result.data.user));
      Router.navigate('#/dashboard');
    } else if (fb) {
      fb.style.color = 'var(--color-danger)';
      fb.textContent = result.message || 'Biometric sign-in failed. Enter passcode or password.';
    }
  },

  renderPasswordView(container, params = {}, knownUser = null) {
    let expiryAlert = '';
    if (params.expired === '1') {
      expiryAlert = `
        <div class="alert alert-danger" role="alert">
          Your session has expired due to inactivity. Please sign in again.
        </div>
      `;
    } else if (params.reset === '1') {
      expiryAlert = `
        <div class="alert alert-success" role="status">
          Password reset successful. Sign in with your new password.
        </div>
      `;
    } else if (params.message) {
      expiryAlert = `<div class="alert alert-danger" role="alert">${App.escapeHtml(params.message)}</div>`;
    }

    const isBioEnabled = localStorage.getItem('gemdata_biometric_enabled') === '1';
    let actionButtonsHtml = `
      <button class="btn-primary" type="submit" id="login-submit" style="margin-top: 8px;">
        Sign In
      </button>
    `;

    if (isBioEnabled) {
      actionButtonsHtml = `
        <div style="display: flex; gap: 12px; margin-top: 8px; width: 100%;">
          <button class="btn-primary" type="submit" id="login-submit" style="flex: 1;">
            Sign In
          </button>
          <button type="button" id="login-biometric" class="btn-primary" style="width: 54px; padding: 0; display: grid; place-items: center; background: var(--color-surface-soft); color: var(--color-primary); border: 2px solid var(--color-primary-soft); border-radius: var(--radius-md); transition: background-color 0.2s;">
            <svg style="width: 24px; height: 24px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 10a2 2 0 0 0-2 2c0 1.02-.1 2.51-.26 4"/>
              <path d="M14 13.12c0 2.38 0 6.38-1 8.88"/>
              <path d="M17.29 21.02c.12-.6.43-2.3.5-3.02"/>
              <path d="M2 12a10 10 0 0 1 18-6"/>
              <path d="M2 16h.01"/>
              <path d="M21.8 16c.2-2 .131-5.354 0-6"/>
              <path d="M5 19.5C5.5 18 6 15 6 12a6 6 0 0 1 .34-2"/>
              <path d="M8.65 22c.21-.66.45-1.32.57-2"/>
              <path d="M9 6.8a6 6 0 0 1 9 5.2v2"/>
            </svg>
          </button>
        </div>
      `;
    }

    const backToPasscodeHtml = knownUser && knownUser.has_login_pin
      ? `<div style="text-align: center; margin-top: 12px;"><a id="login-back-passcode" href="#/login" style="color: var(--color-primary); font-size: 0.85rem; font-weight: 700; text-decoration: none;">Use 6-Digit Passcode</a></div>`
      : '';

    container.innerHTML = `
      <div class="screen-view" style="display: flex; flex-direction: column; justify-content: center; min-height: 100vh; padding: 24px;">
        <div style="text-align: center; margin-bottom: 32px;">
          <h1 style="font-size: 2.25rem; font-weight: 900; color: var(--color-primary); letter-spacing: -1px;">GemData</h1>
          <p style="color: var(--color-text-muted); font-size: 0.95rem; font-weight: 500; margin-top: 6px;">Sign in to manage your mobile utility services.</p>
        </div>

        ${expiryAlert}
        <div id="login-feedback"></div>

        <form id="login-form" style="display: flex; flex-direction: column; gap: 16px;">
          <div class="form-group">
            <label class="form-label" for="login-email">Email Address</label>
            <input class="form-control" type="email" id="login-email" required placeholder="name@domain.com" autocomplete="username" value="${App.escapeHtml(knownUser?.email || '')}">
          </div>
          
          <div class="form-group">
            <label class="form-label" for="login-password">Password</label>
            <input class="form-control" type="password" id="login-password" required placeholder="Enter password" autocomplete="current-password">
            <div style="text-align: right; margin-top: 4px;">
              <a id="login-forgot-link" href="#/forgot-password" style="display: inline-block; padding: 8px 4px; color: var(--color-primary); font-size: 0.85rem; font-weight: 700; text-decoration: none;">Forgot password?</a>
            </div>
          </div>

          ${actionButtonsHtml}
        </form>

        ${backToPasscodeHtml}

        <div style="text-align: center; margin-top: 24px;">
          <p style="font-size: 0.9rem; color: var(--color-text-muted);">
            Don't have an account? 
            <a href="#/register" style="color: var(--color-primary); font-weight: 700; text-decoration: none;">Sign Up</a>
          </p>
        </div>
      </div>
    `;

    document.getElementById('login-form').addEventListener('submit', (e) => this.handleSubmit(e));
    document.getElementById('login-forgot-link')?.addEventListener('click', (e) => {
      e.preventDefault();
      Router.navigate('#/forgot-password');
    });
    document.getElementById('login-back-passcode')?.addEventListener('click', (e) => {
      e.preventDefault();
      Router.navigate('#/login');
    });

    if (isBioEnabled) {
      document.getElementById('login-biometric').addEventListener('click', () => this.handleBiometricLogin());
    }
  },

  async handleBiometricLogin() {
    const creds = await BiometricsEngine.authenticate();
    if (creds && creds.email && creds.password) {
      document.getElementById('login-email').value = creds.email;
      document.getElementById('login-password').value = creds.password;
      
      const form = document.getElementById('login-form');
      if (form) {
        form.dispatchEvent(new Event('submit'));
      }
    }
  },

  async handleSubmit(e) {
    e.preventDefault();
    const feedback = document.getElementById('login-feedback');
    const submitBtn = document.getElementById('login-submit');
    
    const email = document.getElementById('login-email').value;
    const password = document.getElementById('login-password').value;

    let deviceId = localStorage.getItem('gemdata_device_id');
    if (!deviceId) {
      deviceId = 'dev_' + Math.random().toString(36).substring(2, 15) + Math.random().toString(36).substring(2, 15);
      localStorage.setItem('gemdata_device_id', deviceId);
    }

    feedback.innerHTML = '';
    submitBtn.disabled = true;
    submitBtn.textContent = 'Verifying Credentials...';

    const result = await Api.post('/auth/login.php', { 
      email, 
      password,
      device_id: deviceId
    });

    if (result.success) {
      localStorage.setItem('gemdata_refresh_token', result.data.refresh_token);
      localStorage.setItem('gemdata_user_cache', JSON.stringify(result.data.user));
      localStorage.setItem('gemdata_known_user', JSON.stringify({
        email: result.data.user.email,
        full_name: result.data.user.full_name,
        has_login_pin: Boolean(result.data.user.has_login_pin),
      }));

      const isBioEnabled = localStorage.getItem('gemdata_biometric_enabled') === '1';
      if (isBioEnabled && window.BiometricsEngine) {
        await BiometricsEngine.enable(email, password);
      }

      if (!result.data.user.has_login_pin) {
        Router.navigate('#/setup-passcode');
      } else {
        Router.navigate('#/dashboard');
      }
    } else {
      feedback.innerHTML = `
        <div class="alert alert-danger">
          ${result.message || 'Invalid email or password.'}
        </div>
      `;
      submitBtn.disabled = false;
      submitBtn.textContent = 'Sign In';
    }
  },

  unmount() {
    // Cleanup handlers
  }
};

window.ScreenLogin = ScreenLogin;
