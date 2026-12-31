const ScreenSetupPasscode = {
  step: 'create',
  firstPin: '',
  currentPin: '',
  busy: false,

  mount(container) {
    this.step = 'create';
    this.firstPin = '';
    this.currentPin = '';
    this.busy = false;
    this.render(container);
  },

  render(container) {
    const isConfirm = this.step === 'confirm';
    const dots = Array.from({ length: 6 }, (_, i) => {
      const filled = i < this.currentPin.length;
      return `<span style="width: 14px; height: 14px; border-radius: 999px; border: 2px solid var(--color-primary); background: ${filled ? 'var(--color-primary)' : 'transparent'}; transition: background 0.15s;"></span>`;
    }).join('');

    const keys = [
      '1', '2', '3',
      '4', '5', '6',
      '7', '8', '9',
      'skip', '0', 'back'
    ];

    const padHtml = keys.map((k) => {
      if (k === 'skip') {
        return `<button type="button" data-pad-action="skip" style="height: 62px; border: 0; background: transparent; color: var(--color-text-muted); font-size: 0.85rem; font-weight: 700; cursor: pointer;">Skip</button>`;
      }
      if (k === 'back') {
        return `<button type="button" data-pad-action="back" aria-label="Backspace" style="height: 62px; border: 0; background: transparent; color: var(--color-text); display: grid; place-items: center; cursor: pointer;">
          <svg style="width: 24px; height: 24px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2M3 12l6.414-6.414A2 2 0 0110.828 5H19a2 2 0 012 2v10a2 2 0 01-2 2h-8.172a2 2 0 01-1.414-.586L3 12z"/></svg>
        </button>`;
      }
      return `<button type="button" data-pad-digit="${k}" style="height: 62px; border: 0; border-radius: 14px; background: transparent; color: var(--color-text); font-size: 1.55rem; font-weight: 600; cursor: pointer;">${k}</button>`;
    }).join('');

    container.innerHTML = `
      <div class="screen-view" style="display: flex; flex-direction: column; justify-content: space-between; min-height: 100vh; padding: 36px 24px 28px; background: var(--color-surface);">
        <div style="text-align: center; margin-top: 24px;">
          <h1 style="font-size: 1.35rem; font-weight: 800; color: var(--color-text); margin: 0;">${isConfirm ? 'Confirm 6-Digit Passcode' : 'Create 6-Digit Passcode'}</h1>
          <p style="color: var(--color-text-muted); font-size: 0.88rem; margin-top: 6px;">${isConfirm ? 'Re-enter your 6-digit passcode to confirm.' : 'Use this passcode for fast sign in on this device.'}</p>
          <div id="setup-pin-dots" style="display: flex; justify-content: center; gap: 14px; margin-top: 26px;">${dots}</div>
          <div id="setup-pin-feedback" style="margin-top: 16px; min-height: 22px; font-size: 0.85rem; color: var(--color-danger); font-weight: 600;"></div>
        </div>

        <div id="setup-pin-pad" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; max-width: 320px; width: 100%; margin: 0 auto;">
          ${padHtml}
        </div>
      </div>
    `;

    container.querySelectorAll('[data-pad-digit]').forEach((btn) => {
      btn.addEventListener('click', () => this.onDigit(container, btn.dataset.padDigit));
    });
    container.querySelector('[data-pad-action="back"]')?.addEventListener('click', () => this.onBack(container));
    container.querySelector('[data-pad-action="skip"]')?.addEventListener('click', () => Router.navigate('#/dashboard'));
  },

  async onDigit(container, digit) {
    if (this.busy || this.currentPin.length >= 6) return;
    this.currentPin += digit;
    this.render(container);

    if (this.currentPin.length === 6) {
      if (this.step === 'create') {
        this.firstPin = this.currentPin;
        this.currentPin = '';
        this.step = 'confirm';
        this.render(container);
        return;
      }

      if (this.currentPin !== this.firstPin) {
        this.currentPin = '';
        this.firstPin = '';
        this.step = 'create';
        this.render(container);
        const fb = document.getElementById('setup-pin-feedback');
        if (fb) fb.textContent = 'Passcodes did not match. Try again.';
        return;
      }

      this.busy = true;
      const fb = document.getElementById('setup-pin-feedback');
      if (fb) {
        fb.style.color = 'var(--color-text-muted)';
        fb.textContent = 'Saving passcode...';
      }
      const res = await Api.post('/auth/set-login-pin.php', {
        login_pin: this.firstPin,
        confirm_pin: this.currentPin,
      });
      this.busy = false;

      if (res.success) {
        const known = JSON.parse(localStorage.getItem('gemdata_known_user') || '{}');
        known.has_login_pin = true;
        localStorage.setItem('gemdata_known_user', JSON.stringify(known));
        Router.navigate('#/dashboard');
      } else {
        this.currentPin = '';
        this.firstPin = '';
        this.step = 'create';
        this.render(container);
        const errEl = document.getElementById('setup-pin-feedback');
        if (errEl) {
          errEl.style.color = 'var(--color-danger)';
          errEl.textContent = res.message || 'Unable to save passcode.';
        }
      }
    }
  },

  onBack(container) {
    if (this.busy || this.currentPin.length === 0) return;
    this.currentPin = this.currentPin.slice(0, -1);
    this.render(container);
  },
};

window.ScreenSetupPasscode = ScreenSetupPasscode;
