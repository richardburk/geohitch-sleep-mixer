/**
 * GeoHitch Sleep Mixer UI Controller (Hardened Edge-Case Release)
 * Handles sound selection, volume %, thunderstorm sub-sliders, study popups,
 * clipboard URL copying, cascading 24-hour duration validation, and WAV export.
 */
document.addEventListener('DOMContentLoaded', () => {
    const engine = new SleepSoundEngine();
    const catalog = SleepSoundEngine.getCatalog();

    // DOM Elements
    const catalogContainer = document.getElementById('soundCatalog');
    const hoursInput = document.getElementById('hoursInput');
    const minsInput = document.getElementById('minsInput');
    const secsInput = document.getElementById('secsInput');
    const totalDisplay = document.getElementById('totalDurationDisplay');
    const togglePlayBtn = document.getElementById('togglePlayBtn');
    const statusText = document.getElementById('statusText');
    const filenameInput = document.getElementById('filenameInput');
    const downloadMixBtn = document.getElementById('downloadMixBtn');
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
    const communityCountEl = document.getElementById('communityCount');

    // Popup Modal Elements
    const popupOverlay = document.getElementById('studyPopupOverlay');
    const popupTitle = document.getElementById('popupTitle');
    const popupCategory = document.getElementById('popupCategory');
    const popupDesc = document.getElementById('popupDesc');
    const popupStudyTitle = document.getElementById('popupStudyTitle');
    const copyUrlBtn = document.getElementById('copyUrlBtn');
    const copyUrlText = document.getElementById('copyUrlText');
    const copyToast = document.getElementById('copyToast');
    const closePopupBtn = document.getElementById('closePopupBtn');

    let countdownTimer = null;
    let isPlaying = false;
    let isExporting = false;
    let activePopupUrl = '';
    let userEditedFilename = false;
    let hoverTimer = null;

    // 1. Render Sound Catalog Grouped by Category
    const categories = ['Nature & Comfort', 'Wellness Sleep Noise', 'Healing Frequencies'];
    categories.forEach(catName => {
        const items = catalog.filter(s => s.category === catName);
        if (!items.length) return;

        const section = document.createElement('section');
        section.className = 'sound-section';
        section.innerHTML = `<h2 class="section-title">${catName}</h2><div class="sound-grid"></div>`;
        const grid = section.querySelector('.sound-grid');

        items.forEach(sound => {
            const card = document.createElement('div');
            card.className = `sound-card ${sound.defaultChecked ? 'selected' : ''}`;
            card.dataset.id = sound.id;

            let subControlsHtml = '';
            if (sound.hasSubControls) {
                subControlsHtml = `
                    <div class="sub-controls" id="sub_${sound.id}">
                        <div class="slider-row">
                            <label for="rain_${sound.id}">Rain on Metal Roof: <strong id="rainVal_${sound.id}">${sound.defaultRainIntensity}%</strong></label>
                            <input type="range" id="rain_${sound.id}" min="0" max="100" value="${sound.defaultRainIntensity}">
                        </div>
                        <div class="slider-row">
                            <label for="thunder_${sound.id}">Thunder Intensity: <strong id="thunderVal_${sound.id}">${sound.defaultThunderIntensity}%</strong></label>
                            <input type="range" id="thunder_${sound.id}" min="0" max="100" value="${sound.defaultThunderIntensity}">
                        </div>
                    </div>
                `;
            }

            card.innerHTML = `
                <div class="card-top">
                    <label class="checkbox-label">
                        <input type="checkbox" class="sound-check" value="${sound.id}" ${sound.defaultChecked ? 'checked' : ''}>
                        <span class="sound-name">${sound.name}</span>
                    </label>
                    <button type="button" class="info-btn" data-sound-id="${sound.id}" aria-label="Learn more about ${sound.name}">
                        ? Info &amp; Study
                    </button>
                </div>
                <p class="short-reason">${sound.shortReason}</p>
                <div class="volume-control">
                    <div class="slider-row">
                        <label for="vol_${sound.id}">Volume Balance: <strong id="volVal_${sound.id}">${sound.defaultVolume}%</strong> <span class="rec-tag">(Suggested: ${sound.defaultVolume}%)</span></label>
                        <input type="range" class="vol-slider" id="vol_${sound.id}" min="0" max="100" value="${sound.defaultVolume}">
                    </div>
                    ${subControlsHtml}
                </div>
            `;
            grid.appendChild(card);
        });

        catalogContainer.appendChild(section);
    });

    // 2. Card Interactions (Checkboxes, Sliders, Hover/Click Popups)
    catalogContainer.addEventListener('change', (e) => {
        if (e.target.classList.contains('sound-check')) {
            const card = e.target.closest('.sound-card');
            card.classList.toggle('selected', e.target.checked);
            updateActionState();
        }
    });

    catalogContainer.addEventListener('input', (e) => {
        if (e.target.classList.contains('vol-slider')) {
            const id = e.target.id.replace('vol_', '');
            const val = Number(e.target.value);
            document.getElementById(`volVal_${id}`).textContent = `${val}%`;
            const card = e.target.closest('.sound-card');
            const chk = card.querySelector('.sound-check');
            if (!chk.checked && val > 0) {
                chk.checked = true;
                card.classList.add('selected');
            }
            updateActionState();
        } else if (e.target.id.startsWith('rain_')) {
            const id = e.target.id.replace('rain_', '');
            document.getElementById(`rainVal_${id}`).textContent = `${e.target.value}%`;
        } else if (e.target.id.startsWith('thunder_')) {
            const id = e.target.id.replace('thunder_', '');
            document.getElementById(`thunderVal_${id}`).textContent = `${e.target.value}%`;
        }
    });

    catalogContainer.addEventListener('mouseover', (e) => {
        const btn = e.target.closest('.info-btn');
        if (!btn) return;
        if (hoverTimer) clearTimeout(hoverTimer);
        hoverTimer = setTimeout(() => openStudyPopup(btn.dataset.soundId), 350);
    });
    catalogContainer.addEventListener('mouseout', (e) => {
        if (e.target.closest('.info-btn') && hoverTimer) {
            clearTimeout(hoverTimer);
            hoverTimer = null;
        }
    });
    catalogContainer.addEventListener('click', (e) => {
        const btn = e.target.closest('.info-btn');
        if (btn) {
            openStudyPopup(btn.dataset.soundId);
        }
    });

    function openStudyPopup(soundId) {
        if (hoverTimer) {
            clearTimeout(hoverTimer);
            hoverTimer = null;
        }
        const sound = catalog.find(s => s.id === soundId);
        if (!sound) return;

        popupCategory.textContent = sound.category;
        popupTitle.textContent = sound.name;
        popupDesc.textContent = sound.longDescription;
        popupStudyTitle.textContent = sound.studyTitle;
        activePopupUrl = sound.studyUrl;
        copyUrlText.textContent = sound.studyUrl;
        copyToast.classList.remove('visible');

        popupOverlay.classList.add('open');
        popupOverlay.setAttribute('aria-hidden', 'false');
        closePopupBtn.focus();
    }

    function closeStudyPopup() {
        popupOverlay.classList.remove('open');
        popupOverlay.setAttribute('aria-hidden', 'true');
    }

    closePopupBtn.addEventListener('click', closeStudyPopup);
    popupOverlay.addEventListener('click', (e) => {
        if (e.target === popupOverlay) closeStudyPopup();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && popupOverlay.classList.contains('open')) closeStudyPopup();
    });

    copyUrlBtn.addEventListener('click', async () => {
        if (!activePopupUrl) return;
        try {
            await navigator.clipboard.writeText(activePopupUrl);
        } catch (err) {
            const temp = document.createElement('textarea');
            temp.value = activePopupUrl;
            document.body.appendChild(temp);
            temp.select();
            document.execCommand('copy');
            document.body.removeChild(temp);
        }
        copyToast.textContent = 'Copied to clipboard! Paste into a new browser tab to read.';
        copyToast.classList.add('visible');
    });

    // 3. Filename Helpers & Cascading 3-Field Duration Rules (Max 24 Hours = 86,400s)
    filenameInput.addEventListener('input', () => {
        userEditedFilename = filenameInput.value.trim().length > 0;
        if (!userEditedFilename) {
            updateActionState();
        }
    });

    function buildDefaultFilename(mix, totalSeconds) {
        if (!mix.length) return 'geohitch-sleep-mix';
        const slug = mix.map(m => {
            if (m.id.startsWith('freq_')) {
                return m.id.replace('freq_', '') + 'hz';
            }
            return m.id.replace(/[^a-z0-9]/gi, '-');
        }).join('-');

        const durTag = totalSeconds >= 3600
            ? `${Math.round(totalSeconds / 3600)}h`
            : totalSeconds >= 60
                ? `${Math.round(totalSeconds / 60)}m`
                : `${totalSeconds}s`;
        const full = `geohitch-${slug}-${durTag}`;
        return full.length > 200 ? `geohitch-${slug.slice(0, 180)}-${durTag}` : full;
    }

    function sanitizeFilename(raw) {
        const clean = raw.replace(/\.wav$/i, '').replace(/[^a-zA-Z0-9_-]+/g, '-').replace(/^-+|-+$/g, '');
        return clean || 'geohitch-sleep-mix';
    }

    function sanitizeInt(el) {
        const cleaned = el.value.replace(/[^0-9]/g, '');
        el.value = cleaned === '' ? '0' : String(parseInt(cleaned, 10));
        return parseInt(el.value, 10);
    }

    function enforceDurationRules(changedField) {
        let h = sanitizeInt(hoursInput);
        let m = sanitizeInt(minsInput);
        let s = sanitizeInt(secsInput);

        if (changedField === 'hours' && h >= 24) {
            h = 24;
            m = 0;
            s = 0;
        } else if (changedField === 'seconds' && s > 59) {
            h = 0;
            m = 0;
            if (s > 86400) s = 86400;
        } else if (changedField === 'minutes' && m > 59) {
            h = 0;
            if (m > 1440) m = 1440;
            if (m * 60 + s > 86400) s = 0;
        }

        if (h * 3600 + m * 60 + s > 86400) {
            if (changedField === 'hours') { h = 24; m = 0; s = 0; }
            else if (changedField === 'minutes') { m = Math.min(1440, m); s = 0; }
            else { s = Math.min(86400, s); }
        }

        hoursInput.value = h;
        minsInput.value = m;
        secsInput.value = s;

        const total = h * 3600 + m * 60 + s;
        totalDisplay.textContent = formatDuration(total);
        updateActionState();
        return total;
    }

    function formatDuration(sec) {
        if (sec <= 0) return '0s';
        const h = Math.floor(sec / 3600);
        const m = Math.floor((sec % 3600) / 60);
        const s = sec % 60;
        const parts = [];
        if (h > 0) parts.push(`${h}h`);
        if (m > 0) parts.push(`${m}m`);
        if (s > 0) parts.push(`${s}s`);
        return `${parts.join(' ')} (${sec.toLocaleString()}s)`;
    }

    hoursInput.addEventListener('input', () => enforceDurationRules('hours'));
    minsInput.addEventListener('input', () => enforceDurationRules('minutes'));
    secsInput.addEventListener('input', () => enforceDurationRules('seconds'));

    document.querySelectorAll('.preset-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const sec = parseInt(btn.dataset.sec, 10);
            hoursInput.value = Math.floor(sec / 3600);
            minsInput.value = Math.floor((sec % 3600) / 60);
            secsInput.value = sec % 60;
            enforceDurationRules('preset');
        });
    });

    function getSelectedMix() {
        const selections = [];
        document.querySelectorAll('.sound-check:checked').forEach(chk => {
            const id = chk.value;
            const volume = parseInt(document.getElementById(`vol_${id}`).value, 10) || 0;
            const entry = { id, volume };
            if (id === 'thunderstorm') {
                entry.rainIntensity = parseInt(document.getElementById(`rain_${id}`).value, 10) || 0;
                entry.thunderIntensity = parseInt(document.getElementById(`thunder_${id}`).value, 10) || 0;
            }
            selections.push(entry);
        });
        return selections;
    }

    function updateActionState() {
        const totalSeconds = (parseInt(hoursInput.value, 10) || 0) * 3600
                           + (parseInt(minsInput.value, 10) || 0) * 60
                           + (parseInt(secsInput.value, 10) || 0);
        const mix = getSelectedMix();
        const audibleCount = mix.filter(m => m.volume > 0).length;
        const valid = totalSeconds > 0 && audibleCount > 0;

        togglePlayBtn.disabled = isExporting || (!isPlaying && !valid);
        downloadMixBtn.disabled = isExporting || !valid;

        if (!userEditedFilename) {
            filenameInput.value = buildDefaultFilename(mix, totalSeconds);
        }

        if (!isPlaying && !isExporting) {
            if (mix.length === 0) statusText.textContent = 'Check at least one sound below to begin.';
            else if (audibleCount === 0) statusText.textContent = 'Increase at least one checked sound above 0%.';
            else if (totalSeconds <= 0) statusText.textContent = 'Enter a duration greater than 0 seconds.';
            else statusText.textContent = `Ready to play ${audibleCount} sound${audibleCount > 1 ? 's' : ''}.`;
        }
    }

    async function logSessionEvent(actionType, h, m, s, selections) {
        if (!csrfToken) return;
        try {
            const tokRes = await fetch('issue_token.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: csrfToken })
            });
            const tokData = await tokRes.json();
            if (!tokData.ok || !tokData.play_token) return;

            const logRes = await fetch('log_play.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    csrf_token: csrfToken,
                    play_token: tokData.play_token,
                    action_type: actionType,
                    hours: h,
                    minutes: m,
                    seconds: s,
                    selections
                })
            });
            const logData = await logRes.json();
            if (logData.ok && typeof logData.total_plays === 'number' && communityCountEl) {
                communityCountEl.textContent = logData.total_plays.toLocaleString();
            }
        } catch (err) {
            // Silently ignore telemetry errors so playback/download never breaks
        }
    }

    // 4. Playback Controls
    function stopPlayback(finished = false) {
        engine.stop(finished);
        if (countdownTimer) {
            clearInterval(countdownTimer);
            countdownTimer = null;
        }
        isPlaying = false;
        togglePlayBtn.textContent = 'Play Custom Sound Mix';
        togglePlayBtn.classList.remove('playing');
        statusText.textContent = finished ? 'Sleep session finished.' : 'Stopped.';
        updateActionState();
    }

    togglePlayBtn.addEventListener('click', async () => {
        if (isPlaying) {
            stopPlayback(false);
            return;
        }

        const totalSeconds = enforceDurationRules('play');
        const selections = getSelectedMix();
        const audibleCount = selections.filter(m => m.volume > 0).length;
        if (totalSeconds <= 0 || audibleCount === 0) return;

        togglePlayBtn.disabled = true;
        statusText.textContent = 'Preparing your custom soundscape...';

        await new Promise(r => setTimeout(r, 30));

        await engine.play(selections, totalSeconds, () => stopPlayback(true));

        isPlaying = true;
        togglePlayBtn.disabled = false;
        togglePlayBtn.textContent = 'Stop Sound Mix';
        togglePlayBtn.classList.add('playing');

        logSessionEvent(
            'play',
            parseInt(hoursInput.value, 10),
            parseInt(minsInput.value, 10),
            parseInt(secsInput.value, 10),
            selections
        );

        const endTs = Date.now() + totalSeconds * 1000;
        statusText.textContent = `Playing ${audibleCount} sound(s)... ${formatDuration(totalSeconds)} left`;

        countdownTimer = setInterval(() => {
            const rem = Math.ceil((endTs - Date.now()) / 1000);
            if (rem <= 0) {
                stopPlayback(true);
            } else {
                statusText.textContent = `Playing ${audibleCount} sound(s)... ${formatDuration(rem)} left`;
            }
        }, 250);
    });

    // 5. Offline Mix Download with Embedded Metadata
    downloadMixBtn.addEventListener('click', async () => {
        if (isExporting) return;

        const totalSeconds = enforceDurationRules('download');
        const selections = getSelectedMix();
        const audibleCount = selections.filter(m => m.volume > 0).length;
        if (totalSeconds <= 0 || audibleCount === 0) return;

        const safeName = sanitizeFilename(filenameInput.value) + '.wav';
        isExporting = true;
        updateActionState();

        try {
            const wavBlob = await engine.renderDownloadWav(selections, totalSeconds, (msg) => {
                statusText.textContent = msg;
            });

            const url = URL.createObjectURL(wavBlob);
            const a = document.createElement('a');
            a.href = url;
            a.download = safeName;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            setTimeout(() => URL.revokeObjectURL(url), 10000);

            logSessionEvent(
                'download',
                parseInt(hoursInput.value, 10),
                parseInt(minsInput.value, 10),
                parseInt(secsInput.value, 10),
                selections
            );

            statusText.textContent = totalSeconds > 3600
                ? `Downloaded ${safeName} (capped at 60 min for device memory safety).`
                : `Downloaded ${safeName}!`;
        } catch (err) {
            statusText.textContent = 'Error creating download file. Try a shorter duration.';
        } finally {
            isExporting = false;
            updateActionState();
        }
    });

    enforceDurationRules('init');
});

