const BiometricsEngine = {
  getPlugin() {
    if (!window.Capacitor || !window.Capacitor.Plugins) return null;
    return window.Capacitor.Plugins.BiometricAuthNative || window.Capacitor.Plugins.BiometricAuth || null;
  },

  async invokeAuthenticate(plugin, options) {
    if (typeof plugin.internalAuthenticate === 'function') {
      return await plugin.internalAuthenticate(options);
    }
    if (typeof plugin.authenticate === 'function') {
      return await plugin.authenticate(options);
    }
    throw new Error('No biometric authenticate method available on native plugin.');
  },

  // Returns { available, reason, biometryType, deviceIsSecure }
  async getAvailability() {
    const plugin = this.getPlugin();
    if (!plugin || typeof plugin.checkBiometry !== 'function') {
      return {
        available: false,
        reason: 'Biometric plugin is not available on this device.',
        biometryType: 0,
        deviceIsSecure: false,
      };
    }

    try {
      const result = await plugin.checkBiometry();
      const available = result.isAvailable === true && result.deviceIsSecure === true;
      let reason = result.reason || '';
      if (!available && !reason && result.deviceIsSecure === false) {
        reason = 'Set a device screen lock (PIN, pattern, or password) to use biometrics.';
      }
      return {
        available,
        reason,
        biometryType: result.biometryType ?? 0,
        deviceIsSecure: result.deviceIsSecure === true,
      };
    } catch (e) {
      console.warn('[BiometricsEngine] checkBiometry error:', e);
      return {
        available: false,
        reason: 'Unable to check biometric hardware.',
        biometryType: 0,
        deviceIsSecure: false,
      };
    }
  },

  // Check if biometric authentication hardware is available and enrolled on the device.
  async isAvailable() {
    const info = await this.getAvailability();
    return info.available;
  },

  // Return the biometry type label for display (fingerprint / face id / etc.)
  async biometryLabel() {
    const info = await this.getAvailability();
    const labels = { 1: 'Touch ID', 2: 'Face ID', 3: 'Fingerprint', 4: 'Face Auth', 5: 'Iris' };
    return labels[info.biometryType] || 'Fingerprint';
  },

  // Verify biometrics and save sign-in credentials securely.
  async enable(email, password) {
    const plugin = this.getPlugin();
    const Preferences = window.Capacitor?.Plugins?.Preferences;
    if (!plugin || !Preferences) return false;

    const info = await this.getAvailability();
    if (!info.available) {
      alert(info.reason || 'Biometrics are not set up or not available on this device.');
      return false;
    }

    try {
      await this.invokeAuthenticate(plugin, {
        androidTitle: 'GemData Biometric Sign In',
        reason: 'Verify your identity to enable biometric sign in.',
        cancelTitle: 'Cancel',
        allowDeviceCredential: false,
      });

      await Preferences.set({ key: 'gemdata_biometric_email', value: email });
      await Preferences.set({ key: 'gemdata_biometric_password', value: password });
      localStorage.setItem('gemdata_biometric_enabled', '1');
      return true;
    } catch (e) {
      const code = String(e?.code || '');
      if (code !== 'userCancel' && code !== 'systemCancel' && code !== 'userFallback' && e?.code !== 10) {
        console.error('[BiometricsEngine] enable error:', e);
        alert('Biometric enrollment failed. Please try again.');
      }
      return false;
    }
  },

  // Delete saved biometric sign-in credentials.
  async disable() {
    if (!window.Capacitor) return;
    const Preferences = window.Capacitor?.Plugins?.Preferences;
    if (!Preferences) {
      localStorage.removeItem('gemdata_biometric_enabled');
      return;
    }

    try {
      await Preferences.remove({ key: 'gemdata_biometric_email' });
      await Preferences.remove({ key: 'gemdata_biometric_password' });
      localStorage.removeItem('gemdata_biometric_enabled');
    } catch (e) {
      console.error('[BiometricsEngine] disable error:', e);
    }
  },

  // Trigger biometrics prompt and retrieve saved login credentials.
  // Returns { email, password } on success, or null on failure/cancel.
  async authenticate() {
    const plugin = this.getPlugin();
    const Preferences = window.Capacitor?.Plugins?.Preferences;
    if (!plugin || !Preferences) return null;

    try {
      await this.invokeAuthenticate(plugin, {
        androidTitle: 'GemData Sign In',
        reason: 'Sign in to your GemData account securely.',
        cancelTitle: 'Use Password',
        allowDeviceCredential: false,
      });

      const emailResult = await Preferences.get({ key: 'gemdata_biometric_email' });
      const passwordResult = await Preferences.get({ key: 'gemdata_biometric_password' });

      if (emailResult.value && passwordResult.value) {
        return { email: emailResult.value, password: passwordResult.value };
      }
      return null;
    } catch (e) {
      console.info('[BiometricsEngine] authenticate cancelled or failed:', e?.code, e?.message);
      return null;
    }
  }
};

window.BiometricsEngine = BiometricsEngine;
