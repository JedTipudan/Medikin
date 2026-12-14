/**
 * MediKin Web Notifications & Active-Tab Persistent Alarm Engine
 * - Normal Reminder: single gentle chime + browser Notification.
 * - Persistent Alarm: looping Web Audio API chime + prominent Stop/Snooze modal
 *   while the web app tab is open.
 * - Transparent about browser limitation: web browsers cannot guarantee continuous
 *   custom audio after the browser is completely closed (use the Android APK for that).
 */
(function (global) {
  let audioCtx = null;
  let alarmLoopTimer = null;
  let activeAlarmKey = null;
  const firedOccurrences = new Set();

  function registerServiceWorker() {
    if ('serviceWorker' in navigator && global.MEDIKIN) {
      navigator.serviceWorker.register(global.MEDIKIN.baseUrl + '/sw.js').catch(() => {});
    }
  }

  function unlockAudio() {
    const AudioContextCtor = global.AudioContext || global.webkitAudioContext;
    if (!AudioContextCtor) return null;
    if (!audioCtx) audioCtx = new AudioContextCtor();
    if (audioCtx.state === 'suspended') {
      audioCtx.resume().catch(() => {});
    }
    return audioCtx;
  }

  function playToneSequence(isAlarm) {
    const ctx = unlockAudio();
    if (!ctx) return false;
    try {
      const now = ctx.currentTime;
      const notes = isAlarm ? [659.25, 880.0, 1046.5] : [587.33, 880.0];
      notes.forEach((freq, i) => {
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = isAlarm ? 'triangle' : 'sine';
        osc.frequency.setValueAtTime(freq, now + i * 0.22);
        gain.gain.setValueAtTime(0.001, now + i * 0.22);
        gain.gain.exponentialRampToValueAtTime(isAlarm ? 0.22 : 0.14, now + i * 0.22 + 0.03);
        gain.gain.exponentialRampToValueAtTime(0.001, now + i * 0.22 + 0.2);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(now + i * 0.22);
        osc.stop(now + i * 0.22 + 0.21);
      });
      return true;
    } catch {
      return false;
    }
  }

  function stopAlarm() {
    if (alarmLoopTimer) {
      clearInterval(alarmLoopTimer);
      alarmLoopTimer = null;
    }
    activeAlarmKey = null;
    const modal = document.getElementById('medikin-web-alarm-modal');
    if (modal) modal.remove();
  }

  function startPersistentAlarm({ key, title, body, snoozeMinutes = 5, onRecord = null }) {
    if (activeAlarmKey && activeAlarmKey === key) return; // Prevent duplicate simultaneous alarms
    stopAlarm();
    activeAlarmKey = key || ('alarm-' + Date.now());

    playToneSequence(true);
    alarmLoopTimer = setInterval(() => playToneSequence(true), 2200);

    showLocalReminder(title, body).catch(() => {});

    const backdrop = document.createElement('div');
    backdrop.id = 'medikin-web-alarm-modal';
    backdrop.className = 'modal-backdrop open';
    backdrop.style.zIndex = '200';
    backdrop.innerHTML = `
      <div class="modal-dialog" style="max-width:440px;text-align:center;border:2px solid var(--mk-teal);">
        <div class="badge badge-teal" style="margin-bottom:10px;">PERSISTENT ALARM</div>
        <h3 style="margin:0 0 6px;font-size:21px;font-weight:800;">${String(title).replace(/</g, '&lt;')}</h3>
        <p style="margin:0 0 18px;color:var(--mk-text-secondary);font-size:14px;">${String(body).replace(/</g, '&lt;')}</p>
        <p style="margin:0 0 18px;font-size:12px;color:var(--mk-text-muted);">Stopping this alarm silences the sound only — please record Taken, Given, or Skipped separately.</p>
        <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
          <button type="button" id="mk-alarm-stop" class="btn btn-primary">Stop Alarm</button>
          <button type="button" id="mk-alarm-snooze" class="btn btn-soft">Snooze (${snoozeMinutes} min)</button>
          ${onRecord ? '<button type="button" id="mk-alarm-record" class="btn btn-secondary">Record Dose</button>' : ''}
        </div>
      </div>`;
    document.body.appendChild(backdrop);

    document.getElementById('mk-alarm-stop').onclick = () => stopAlarm();
    document.getElementById('mk-alarm-snooze').onclick = () => {
      stopAlarm();
      if (global.MediKinAPI) global.MediKinAPI.showToast(`Alarm snoozed for ${snoozeMinutes} minute(s).`, 'default');
      setTimeout(() => {
        startPersistentAlarm({ key: key + '-snooze-' + Date.now(), title, body: body + ' (Snoozed)', snoozeMinutes, onRecord });
      }, snoozeMinutes * 60 * 1000);
    };
    const recBtn = document.getElementById('mk-alarm-record');
    if (recBtn && onRecord) {
      recBtn.onclick = () => {
        stopAlarm();
        onRecord();
      };
    }
  }

  async function requestPermission() {
    unlockAudio();
    if (!('Notification' in global)) {
      global.MediKinAPI.showToast('This browser does not support desktop notifications.', 'error');
      return 'unsupported';
    }
    const perm = await Notification.requestPermission();
    if (perm === 'granted') {
      global.MediKinAPI.showToast('Browser notifications & alarm audio enabled!', 'success');
    } else {
      global.MediKinAPI.showToast('Notification permission was not granted.', 'error');
    }
    return perm;
  }

  async function showLocalReminder(title, body, mode = 'normal') {
    if (mode === 'persistent_alarm') {
      startPersistentAlarm({ key: 'manual-' + Date.now(), title, body });
      return true;
    }
    playToneSequence(false);
    if (!('Notification' in global)) return false;
    if (Notification.permission !== 'granted') {
      const perm = await Notification.requestPermission();
      if (perm !== 'granted') return false;
    }
    const icon = (global.MEDIKIN ? global.MEDIKIN.baseUrl : '') + '/assets/img/medikin-logo.svg';
    try {
      const reg = await navigator.serviceWorker.getRegistration();
      if (reg && reg.showNotification) {
        await reg.showNotification(title, { body, icon, badge: icon, tag: 'medikin-reminder' });
        return true;
      }
    } catch {}
    new Notification(title, { body, icon });
    return true;
  }

  function previewAlarmSound() {
    const ok = playToneSequence(true);
    if (!ok && global.MediKinAPI) {
      global.MediKinAPI.showToast('Tap Enable Alarm Sound first to unlock browser audio.', 'error');
    }
  }

  function format12h(hhmm) {
    const parts = String(hhmm || '').split(':');
    const h = parseInt(parts[0], 10);
    const m = parts[1] || '00';
    if (isNaN(h)) return hhmm;
    const suffix = h >= 12 ? 'PM' : 'AM';
    const h12 = h % 12 || 12;
    return `${h12}:${m} ${suffix}`;
  }

  function currentPhHHMM() {
    try {
      const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Manila',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false
      }).formatToParts(new Date());
      const h = (parts.find((p) => p.type === 'hour') || {}).value || '00';
      const m = (parts.find((p) => p.type === 'minute') || {}).value || '00';
      return `${h === '24' ? '00' : h}:${m}`;
    } catch {
      const now = new Date();
      return String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
    }
  }

  function checkDueOccurrences(doses, snoozeMinutes = 5, onRecord = null) {
    const curHHMM = currentPhHHMM();
    (doses || []).forEach((d) => {
      if (d.status !== 'scheduled') return;
      const slotHHMM = String(d.scheduled_time || '').slice(0, 5);
      const uniqueKey = `occ-${d.id}-${slotHHMM}`;
      if (slotHHMM === curHHMM && !firedOccurrences.has(uniqueKey)) {
        firedOccurrences.add(uniqueKey);
        const title = `Medication Due: ${d.medication_name}`;
        const body = `${d.patient_name} — ${d.prescribed_dosage} ${d.unit} (${format12h(slotHHMM)})`;
        if (d.reminder_mode === 'persistent_alarm') {
          startPersistentAlarm({ key: uniqueKey, title, body, snoozeMinutes, onRecord: onRecord ? () => onRecord(d) : null });
        } else {
          showLocalReminder(title, body, 'normal');
        }
      }
    });
  }

  registerServiceWorker();

  global.MediKinNotifications = {
    requestPermission,
    showLocalReminder,
    startPersistentAlarm,
    stopAlarm,
    previewAlarmSound,
    unlockAudio,
    checkDueOccurrences
  };
})(window);
