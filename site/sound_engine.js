/**
 * GeoHitch Sleep Soundscape Engine (v1.1)
 * Zero-footprint Web Audio API synthesizer for live mixing & offline rendering.
 */
class SleepSoundEngine {
    constructor() {
        this.ctx = null;
        this.masterGain = null;
        this.compressor = null;
        this.activeNodes = [];
        this.bufferCache = new Map();
        this.isPlaying = false;
        this.stopTimeout = null;
        this.cleanupTimeout = null;
    }


    /**
     * Catalog of all available sounds with plain-English descriptions,
     * wellness study links, and recommended default volumes (0-100%).
     */
    static getCatalog() {
        return [
            {
                id: 'cat_purr',
                category: 'Nature & Comfort',
                name: 'Cat Purr',
                defaultChecked: true,
                defaultVolume: 75,
                shortReason: 'Soft, rhythmic purring that feels like a sleepy cat beside you.',
                longDescription: 'A gentle, low-pitched purr cycling with slow, relaxed breathing (~2.9 seconds per breath). Rhythmic low-frequency vibrations help calm a busy mind and lower stress before sleep. Suggested volume: 70%â€“85% as your main cozy sound, or 40%â€“50% under rain.',
                studyTitle: 'Weak closed-loop vibrational stimulation improves slow-wave sleep depth & parasympathetic tone (Sleep, 2021 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/33367712/'
            },
            {
                id: 'ocean_waves',
                category: 'Nature & Comfort',
                name: 'Ocean Waves',
                defaultChecked: false,
                defaultVolume: 55,
                shortReason: 'Slow, rolling beach waves that rise and fall gently.',
                longDescription: 'Steady surf waves wash over the shore every 8 to 11 seconds. Slow, predictable nature sounds help slow your breathing and mask sudden nighttime noises like traffic or footsteps. Suggested volume: 50%â€“65% on its own, or 35%â€“45% mixed with Cat Purr.',
                studyTitle: 'Naturalistic vs. artificial sounds: parasympathetic activation & stress recovery (Scientific Reports, 2017 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/28345604/'
            },
            {
                id: 'thunderstorm',
                category: 'Nature & Comfort',
                name: 'Thunderstorm & Rain on Metal Roof',
                defaultChecked: false,
                defaultVolume: 65,
                hasSubControls: true,
                defaultRainIntensity: 65,
                defaultThunderIntensity: 60,
                shortReason: 'Cozy rain tapping on a tin roof with distant rolling thunder.',
                longDescription: 'Combines steady rain drops hitting a resonant metal roof with deep, rolling thunder in the distance. You can adjust the rain and thunder separately to create anything from a light drizzle to a heavy storm. Suggested volume: 55%â€“75%.',
                studyTitle: 'Stress recovery during exposure to nature sound vs. environmental noise (Int. J. Environ. Res. Public Health, 2010 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/20617017/'
            },
            {
                id: 'brown_noise',
                category: 'Wellness Sleep Noise',
                name: 'Brown Noise (Deep Waterfall)',
                defaultChecked: false,
                defaultVolume: 50,
                shortReason: 'Deep, heavy bass rumble like a distant waterfall or strong river.',
                longDescription: 'Brown noise lowers high-pitched hiss and boosts warm, deep bass tones. Many people who find static too sharp prefer brown noise to quiet racing thoughts and block low rumbling noises. Suggested volume: 45%â€“60%.',
                studyTitle: 'Broadband sound administration improves sleep onset latency in transient insomnia (Frontiers in Neurology, 2017 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/29312136/'
            },
            {
                id: 'pink_noise',
                category: 'Wellness Sleep Noise',
                name: 'Pink Noise (Steady Soft Rain)',
                defaultChecked: false,
                defaultVolume: 45,
                shortReason: 'Balanced, gentle rainfall sound shown to support deeper sleep.',
                longDescription: 'Pink noise balances bass and treble just like steady leaves rustling or soft rain. Sleep studies show gentle pink noise can help stabilize brain waves during deep sleep. Suggested volume: 40%â€“55%.',
                studyTitle: 'Acoustic pink-noise stimulation during sleep enhances slow-wave activity & memory (Frontiers in Human Neuroscience, 2017 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/28337134/'
            },
            {
                id: 'box_fan',
                category: 'Wellness Sleep Noise',
                name: 'Box Fan Hum',
                defaultChecked: false,
                defaultVolume: 45,
                shortReason: 'Familiar, steady bedroom fan airflow and gentle motor hum.',
                longDescription: 'Recreates the comforting, uninterrupted hum of a classic bedroom box fan. Great for travelers who miss their home fan when sleeping in quiet or unfamiliar hotel rooms. Suggested volume: 40%â€“55%.',
                studyTitle: 'Effects of continuous masking noise on sleep in high-noise bedroom environments (Sleep Medicine, 2021 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/34049045/'
            },
            {
                id: 'hearth_fire',
                category: 'Wellness Sleep Noise',
                name: 'Warm Hearth Fire',
                defaultChecked: false,
                defaultVolume: 55,
                shortReason: 'Cozy fireplace warmth with gentle, crisp wood crackles.',
                longDescription: 'A low, warm fire bed paired with crisp, natural wood popsâ€”without harsh static hiss. Creates a safe, cozy cabin feeling that helps your body wind down before bed. Suggested volume: 45%â€“65%.',
                studyTitle: 'Hearth and campfire influences on arterial blood pressure & fireside relaxation (Evolutionary Psychology, 2014 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/25387270/'
            },
            // --- 10 Healing / Solfeggio Frequencies ---
            {
                id: 'freq_174',
                category: 'Healing Frequencies',
                name: '174 Hz â€” Body Comfort & Tension Ease',
                freq: 174,
                defaultChecked: false,
                defaultVolume: 30,
                shortReason: 'Deep, warm wave used to help tired muscles let go of tension.',
                longDescription: 'The lowest of the traditional wellness tones, 174 Hz swells gently in and out to create a grounding, calming wave. Includes subtle warm overtones so you can hear it clearly even on laptop or phone speakers. Suggested volume: 20%â€“35%.',
                studyTitle: 'The effect of low-frequency sound stimulation on pain, sleep, and relaxation (Pain Research & Management, 2015 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/25545161/'
            },
            {
                id: 'freq_285',
                category: 'Healing Frequencies',
                name: '285 Hz â€” Deep Rest & Renewal',
                freq: 285,
                defaultChecked: false,
                defaultVolume: 25,
                shortReason: 'Warm, soothing wave used in sound baths for physical rest.',
                longDescription: 'A low, steady harmonic wave that rises and falls smoothly during evening rest to help your body feel settled and restored. Suggested volume: 15%â€“30%.',
                studyTitle: 'Effects of singing bowl sound meditation on mood, tension, and fatigue (J. Evidence-Based Complementary & Alternative Medicine, 2017 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/27694559/'
            },
            {
                id: 'freq_396',
                category: 'Healing Frequencies',
                name: '396 Hz â€” Letting Go of Worry',
                freq: 396,
                defaultChecked: false,
                defaultVolume: 22,
                shortReason: 'Grounding wave chosen to quiet bedtime stress and overthinking.',
                longDescription: 'A warm mid-low wave used in sound therapy to ease heavy feelings and help you release the stress of a long day. Suggested volume: 15%â€“25%.',
                studyTitle: 'Effect of sleep ambient music on bedtime anxiety, mood, and sleep quality (Frontiers in Psychology, 2023 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/37484105/'
            },
            {
                id: 'freq_417',
                category: 'Healing Frequencies',
                name: '417 Hz â€” Fresh Reset & Calm',
                freq: 417,
                defaultChecked: false,
                defaultVolume: 22,
                shortReason: 'Gentle, rolling wave to clear mental clutter before sleep.',
                longDescription: 'Used in relaxation routines to help transition from a busy workday into quiet nighttime rest. Suggested volume: 15%â€“25%.',
                studyTitle: 'Effects of sound interventions on mental stress & autonomic responses: scoping review (JMIR Mental Health, 2025 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/40127440/'
            },
            {
                id: 'freq_432',
                category: 'Healing Frequencies',
                name: '432 Hz â€” Natural Deep Calm',
                freq: 432,
                defaultChecked: false,
                defaultVolume: 25,
                shortReason: 'Warm, natural tuning shown to slow heart rate and encourage sleep.',
                longDescription: 'Often called "natural tuning," 432 Hz is slightly warmer than standard concert pitch and has been studied for helping lower heart rate before sleep. Suggested volume: 15%â€“30%.',
                studyTitle: 'Music tuned to 432 Hz vs. 440 Hz reduces mean heart rate: double-blind crossover pilot study (Explore, 2019 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/31031095/'
            },
            {
                id: 'freq_528',
                category: 'Healing Frequencies',
                name: '528 Hz â€” Peace & Stress Relief',
                freq: 528,
                defaultChecked: false,
                defaultVolume: 20,
                shortReason: 'Bright, peaceful wave studied for lowering stress hormones.',
                longDescription: 'One of the most studied wellness frequencies, 528 Hz has been shown in small clinical trials to lower cortisol (stress hormone) levels after just minutes of listening. Suggested volume: 12%â€“25%.',
                studyTitle: 'Sound-based meditation using 528 Hz audio reduces anxiety & salivary cortisol: RCT (Cureus, 2026 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/42694510/'
            },
            {
                id: 'freq_639',
                category: 'Healing Frequencies',
                name: '639 Hz â€” Emotional Balance & Warmth',
                freq: 639,
                defaultChecked: false,
                defaultVolume: 18,
                shortReason: 'Soft, comforting chime-like wave for peaceful mood balance.',
                longDescription: 'A higher, gentle tone associated with emotional comfort and harmony. Best kept at a low percentage blended with rain or ocean waves. Suggested volume: 10%â€“22%.',
                studyTitle: 'Slow-wave brain-wave music stimulation improves restorative sleep quality: EEG study (Frontiers in Neuroscience, 2020 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/32116514/'
            },
            {
                id: 'freq_741',
                category: 'Healing Frequencies',
                name: '741 Hz â€” Mental Clarity & Quiet Mind',
                freq: 741,
                defaultChecked: false,
                defaultVolume: 15,
                shortReason: 'Light, clear wave used to settle racing thoughts.',
                longDescription: 'A crisp upper-mid tone used in mindfulness practices to help quiet mental chatter. Because higher frequencies carry easily, keep the volume low. Suggested volume: 10%â€“20%.',
                studyTitle: 'Mindfulness meditation and sleep quality: systematic review & meta-analysis of RCTs (Annals of the NY Academy of Sciences, 2019 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/30575050/'
            },
            {
                id: 'freq_852',
                category: 'Healing Frequencies',
                name: '852 Hz â€” Deep Inner Calm',
                freq: 852,
                defaultChecked: false,
                defaultVolume: 15,
                shortReason: 'Airy, peaceful wave for deep meditation and quiet rest.',
                longDescription: 'A high, delicate tone often used at the end of guided meditation to encourage stillness. Suggested volume: 10%â€“18%.',
                studyTitle: 'Alpha and theta brainwave oscillations across progressive levels of meditation depth (Neuroscience of Consciousness, 2021 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/34858638/'
            },
            {
                id: 'freq_963',
                category: 'Healing Frequencies',
                name: '963 Hz â€” Quiet Stillness',
                freq: 963,
                defaultChecked: false,
                defaultVolume: 12,
                shortReason: 'Subtle, crystalline wave for peaceful background stillness.',
                longDescription: 'The highest traditional wellness tone. A very faint layer adds a gentle shimmer above deep sounds like Brown Noise or Ocean Waves. Suggested volume: 8%â€“15%.',
                studyTitle: 'Quantitative EEG study of meditation and acoustic frequency entrainment (J. Alternative & Complementary Medicine, 2011 / PubMed)',
                studyUrl: 'https://pubmed.ncbi.nlm.nih.gov/21480784/'
            }
        ];
    }

    /**
     * Generates a reusable 60-second AudioBuffer for the v8 Cat Purr
     */
    _createCatPurrBuffer(ctx) {
        const sampleRate = ctx.sampleRate;
        const duration = 60;
        const length = sampleRate * duration;
        const buffer = ctx.createBuffer(1, length, sampleRate);
        const data = buffer.getChannelData(0);

        const twoPi = 2.0 * Math.PI;
        const breathPeriod = 2.90;
        let phase = 0.0;
        let rateDrift = 0.0;
        let flapScale = 1.0;
        let lp1 = 0.0;
        let lp2 = 0.0;

        for (let i = 0; i < length; i++) {
            const t = i / sampleRate;
            const cycleT = t - breathPeriod * Math.floor(t / breathPeriod);

            let breathWave, inhaleFlag;
            if (cycleT < 1.30) {
                breathWave = Math.max(0.0, Math.sin((cycleT / 1.30) * Math.PI));
                inhaleFlag = 1.0;
            } else {
                breathWave = Math.max(0.0, Math.sin(((cycleT - 1.30) / 1.60) * Math.PI));
                inhaleFlag = 0.0;
            }

            const jitterRaw = (Math.random() - 0.5) * 2.0;
            rateDrift += 0.0010 * (jitterRaw - rateDrift);

            const breathEnv = 0.28 + 0.72 * Math.pow(breathWave, 1.3);
            const purrFreq = 24.0 + 2.2 * (inhaleFlag * breathWave) + 0.8 * rateDrift;

            phase += (twoPi * purrFreq) / sampleRate;
            if (phase >= twoPi) {
                phase -= twoPi;
                flapScale = 0.88 + 0.24 * Math.random();
            }

            const pos = phase / twoPi;
            const sinPos = Math.max(0.0, Math.sin(Math.PI * pos));
            const softPulse = flapScale * Math.pow(sinPos, 2.2);

            const throatVoice = softPulse * (
                0.65 * Math.sin(twoPi * 4.5 * pos) +
                0.50 * Math.sin(twoPi * 6.5 * pos) +
                0.28 * Math.sin(twoPi * 8.5 * pos)
            );

            const subBody = 0.42 * Math.sin(2.0 * phase) + 0.22 * Math.sin(3.0 * phase);

            lp1 += 0.048 * (jitterRaw - lp1);
            lp2 += 0.048 * (lp1 - lp2);
            const velvetyAir = softPulse * lp2 * 1.4;

            let fadeEnv = 1.0;
            if (t < 0.5) fadeEnv = 0.5 * (1.0 - Math.cos((t / 0.5) * Math.PI));
            else if (t > duration - 0.5) fadeEnv = 0.5 * (1.0 - Math.cos(((duration - t) / 0.5) * Math.PI));

            const rawMix = fadeEnv * breathEnv * (throatVoice + subBody + velvetyAir) * 0.95;
            data[i] = Math.tanh(rawMix) * 0.90;
        }
        return buffer;
    }

    /**
     * Generates a seamless 16-second Brown Noise loop buffer
     */
    _createBrownNoiseBuffer(ctx) {
        const length = ctx.sampleRate * 16;
        const buffer = ctx.createBuffer(1, length, ctx.sampleRate);
        const data = buffer.getChannelData(0);
        let lastOut = 0.0;

        for (let i = 0; i < length; i++) {
            const white = Math.random() * 2 - 1;
            lastOut = (lastOut + (0.02 * white)) / 1.02;
            data[i] = lastOut * 3.2;
        }
        const fadeLen = Math.floor(ctx.sampleRate * 0.5);
        for (let i = 0; i < fadeLen; i++) {
            const w = i / fadeLen;
            data[i] = data[i] * w + data[length - fadeLen + i] * (1 - w);
        }
        return buffer;
    }

    /**
     * Generates a seamless 16-second Pink Noise loop buffer
     */
    _createPinkNoiseBuffer(ctx) {
        const length = ctx.sampleRate * 16;
        const buffer = ctx.createBuffer(1, length, ctx.sampleRate);
        const data = buffer.getChannelData(0);
        let b0 = 0, b1 = 0, b2 = 0, b3 = 0, b4 = 0, b5 = 0, b6 = 0;

        for (let i = 0; i < length; i++) {
            const white = Math.random() * 2 - 1;
            b0 = 0.99886 * b0 + white * 0.0555179;
            b1 = 0.99332 * b1 + white * 0.0750759;
            b2 = 0.96900 * b2 + white * 0.1538520;
            b3 = 0.86650 * b3 + white * 0.3104856;
            b4 = 0.55000 * b4 + white * 0.5329522;
            b5 = -0.7616 * b5 - white * 0.0168980;
            data[i] = (b0 + b1 + b2 + b3 + b4 + b5 + b6 + white * 0.5362) * 0.08;
            b6 = white * 0.115926;
        }
        const fadeLen = Math.floor(ctx.sampleRate * 0.5);
        for (let i = 0; i < fadeLen; i++) {
            const w = i / fadeLen;
            data[i] = data[i] * w + data[length - fadeLen + i] * (1 - w);
        }
        return buffer;
    }

    /**
     * Generates a 45-second Rain + Scaled Multi-Scale Thunder Buffer
     * Modeled directly on Rain_uM6Ah5.m4a (natural crisp rain curtain + scaled-up deep thunder rolls)
     */
    _createThunderstormBuffer(ctx, rainIntensity, thunderIntensity) {
        const sampleRate = ctx.sampleRate;
        const duration = 45;
        const length = sampleRate * duration;
        const buffer = ctx.createBuffer(1, length, sampleRate);
        const data = buffer.getChannelData(0);

        const rainNorm = Math.max(0, Math.min(1, Number(rainIntensity) / 100));
        const thunderNorm = Math.max(0, Math.min(1, Number(thunderIntensity) / 100));

        // 1. Render Clean, Wet Rain Curtain (rolls off static fuzz above 2.2 kHz)
        const rainTrack = new Float32Array(length);
        const cRainTop    = 1 - Math.exp((-2 * Math.PI * 2200) / sampleRate); // Removes high-frequency static/fuzz
        const cRainBody   = 1 - Math.exp((-2 * Math.PI * 650) / sampleRate);  // Warm, wet mid-body
        const cRainBottom = 1 - Math.exp((-2 * Math.PI * 220) / sampleRate);  // Removes low-end mud

        let rTop1 = 0, rTop2 = 0, rBody = 0, rBottom = 0;
        let dropEnv = 0, dropLp = 0;
        const dropDecay = Math.exp(-1.0 / (sampleRate * 0.0018)); // Crisp 1.8ms wet water drop

        for (let i = 0; i < length; i++) {
            const white = Math.random() * 2 - 1;

            // Smooth, wet rainfall wash (2-pole rolloff above 2.2 kHz eliminates fuzz completely)
            rTop1   += cRainTop * (white - rTop1);
            rTop2   += cRainTop * (rTop1 - rTop2);
            rBody   += cRainBody * (white - rBody);
            rBottom += cRainBottom * (white - rBottom);

            const cleanWash = ((rTop2 * 0.45 + rBody * 0.65) - rBottom * 0.85) * 0.55;

            // Individual clean water drops hitting leaves/roof (added cleanly, never chopping the wash)
            const dropProb = (25.0 + 140.0 * rainNorm) / sampleRate;
            if (Math.random() < dropProb) {
                dropEnv = Math.max(dropEnv, (0.20 + 0.80 * Math.pow(Math.random(), 1.8)) * (0.35 + 0.65 * rainNorm));
            }
            dropEnv *= dropDecay;
            dropLp += cRainTop * (white - dropLp);

            const crispDrops = dropEnv * dropLp * 0.65;
            rainTrack[i] = rainNorm * (cleanWash + crispDrops);
        }

        // 2. Render Scaled-Up Thunder Track (matching Rain_uM6Ah5.m4a rumble timbre, boosted in loudness)
        const thunderTrack = new Float32Array(length);
        let peakThunder = 0.0001;

        if (thunderNorm > 0.01) {
            const cSub  = 1 - Math.exp((-2 * Math.PI * 95) / sampleRate);  // ~95 Hz deep atmospheric pressure
            const cBody = 1 - Math.exp((-2 * Math.PI * 220) / sampleRate); // ~220 Hz warm speaker-audible rumble
            const cTear = 1 - Math.exp((-2 * Math.PI * 420) / sampleRate); // ~420 Hz sky-tearing crackle

            let sub1 = 0, sub2 = 0;
            let body1 = 0, body2 = 0;
            let tear1 = 0, tear2 = 0;
            let turb = 0.5;

            const baseEvents = [
                { time: 1.5,  amp: 0.48, boom: 0.40, crack: 0.25, len: 5.0 }, // Medium roll
                { time: 6.5,  amp: 1.00, boom: 1.00, crack: 1.00, len: 9.8 }, // Gigantic close strike
                { time: 17.5, amp: 0.28, boom: 0.20, crack: 0.00, len: 3.8 }, // Small distant rumble (like recording)
                { time: 22.0, amp: 0.78, boom: 0.75, crack: 0.60, len: 7.6 }, // Large overhead strike
                { time: 30.2, amp: 0.24, boom: 0.16, crack: 0.00, len: 3.5 }, // Small far horizon mutter
                { time: 34.0, amp: 0.96, boom: 0.95, crack: 0.92, len: 9.2 }, // Gigantic second strike
                { time: 40.8, amp: 0.45, boom: 0.36, crack: 0.20, len: 4.6 }  // Medium trailing roll
            ];

            // Randomize 0, 1, or 2 pre-thunder sky tears per strike
            const events = baseEvents.map(ev => {
                const tearCount = ev.crack > 0 ? Math.floor(Math.random() * 3) : 0;
                const tears = [];
                let cursor = 0.0;
                for (let k = 0; k < tearCount; k++) {
                    tears.push({
                        offset: cursor,
                        gain: (0.55 + 0.45 * Math.random()) * (k === tearCount - 1 ? 1.0 : 0.72),
                        duration: 0.14 + Math.random() * 0.12
                    });
                    cursor += 0.16 + Math.random() * 0.22;
                }
                return { ...ev, tears, mainDelay: cursor };
            });

            for (let i = 0; i < length; i++) {
                const t = i / sampleRate;
                const white = Math.random() * 2 - 1;

                let boomEnv = 0;
                let rollEnv = 0;
                let tearEnv = 0;

                for (let e = 0; e < events.length; e++) {
                    const ev = events[e];
                    const dt = t - ev.time;
                    if (dt >= 0 && dt < ev.len) {
                        for (let k = 0; k < ev.tears.length; k++) {
                            const tr = ev.tears[k];
                            const tdt = dt - tr.offset;
                            if (tdt >= 0 && tdt < tr.duration * 2.5) {
                                const rise = Math.min(1, tdt / 0.022);
                                const fall = Math.exp(-tdt / tr.duration);
                                const flutter = 0.65 + 0.35 * Math.sin(tdt * 95.0 + k * 2.3);
                                tearEnv = Math.max(tearEnv, ev.crack * tr.gain * rise * fall * flutter);
                            }
                        }

                        const mdt = dt - ev.mainDelay;
                        if (mdt >= 0) {
                            if (ev.boom > 0 && mdt < ev.len * 0.85) {
                                const bAtt = Math.min(1, mdt / 0.045);
                                const bDec = Math.exp(-mdt / (ev.len * 0.32));
                                boomEnv = Math.max(boomEnv, ev.boom * bAtt * bDec);
                            }

                            const rAtt = Math.min(1, mdt / 0.16);
                            const rDec = Math.exp(-mdt / (ev.len * 0.52));
                            const echo = 0.58
                                + 0.28 * Math.sin(mdt * 3.9 + e * 1.7)
                                + 0.20 * Math.sin(mdt * 8.9 + e * 2.5)
                                + 0.14 * Math.sin(mdt * 15.8 + e);
                            const rVal = ev.amp * rAtt * rDec * Math.max(0.22, echo);
                            if (rVal > rollEnv) rollEnv = rVal;
                        }
                    }
                }

                sub1  += cSub  * (white - sub1);
                sub2  += cSub  * (sub1 - sub2);
                body1 += cBody * (white - body1);
                body2 += cBody * (body1 - body2);
                tear1 += cTear * (white - tear1);
                tear2 += cTear * (tear1 - tear2);

                turb += 0.0028 * (Math.abs(white) * 2.0 - turb);

                const rawThunder =
                    boomEnv * (sub2 * 4.5 + body2 * 2.6) +
                    rollEnv * (0.55 + turb) * (body2 * 2.8 + sub2 * 3.0) +
                    tearEnv * (tear2 * 2.6 + body1 * 1.5);

                thunderTrack[i] = rawThunder;
                const absVal = Math.abs(rawThunder);
                if (absVal > peakThunder) peakThunder = absVal;
            }
        }

        // 3. Mix Natural Rain Curtain + Scaled-Up Thunder
        const thunderDrive = Math.pow(thunderNorm, 1.30) * 4.6;
        const thunderScale = thunderDrive / peakThunder;

        for (let i = 0; i < length; i++) {
            const rainOut = rainTrack[i] * 0.45;
            const thunderOut = Math.tanh(thunderTrack[i] * thunderScale) * Math.min(1.0, thunderNorm * 1.2);
            data[i] = Math.tanh(rainOut + thunderOut) * 0.96;
        }

        // Seamless loop crossfade
        const fadeLen = Math.floor(sampleRate * 1.2);
        for (let i = 0; i < fadeLen; i++) {
            const w = i / fadeLen;
            data[i] = data[i] * w + data[length - fadeLen + i] * (1 - w);
        }
        return buffer;
    }

    /**
     * Generates a 32-second Ocean Waves surf buffer
     */
    _createOceanWavesBuffer(ctx) {
        const sampleRate = ctx.sampleRate;
        const duration = 32;
        const length = sampleRate * duration;
        const buffer = ctx.createBuffer(1, length, sampleRate);
        const data = buffer.getChannelData(0);

        let b0 = 0, b1 = 0, b2 = 0, surfLp = 0;

        for (let i = 0; i < length; i++) {
            const t = i / sampleRate;
            const white = Math.random() * 2 - 1;

            b0 = 0.998 * b0 + white * 0.035;
            b1 = 0.990 * b1 + white * 0.070;
            b2 = 0.960 * b2 + white * 0.140;
            const pink = b0 + b1 + b2;

            const waveA = 0.5 * (1 - Math.cos((2 * Math.PI * 4 * t) / duration));
            const waveB = 0.5 * (1 - Math.cos((2 * Math.PI * 3 * t) / duration));
            const swell = 0.18 + 0.82 * Math.pow(0.6 * waveA + 0.4 * waveB, 1.8);

            const cutoff = 0.04 + 0.22 * swell;
            surfLp += cutoff * (pink - surfLp);

            data[i] = Math.tanh(swell * surfLp * 1.8) * 0.85;
        }
        return buffer;
    }

    /**
     * Generates a 12-second Box Fan Hum buffer
     */
    _createBoxFanBuffer(ctx) {
        const sampleRate = ctx.sampleRate;
        const duration = 12;
        const length = sampleRate * duration;
        const buffer = ctx.createBuffer(1, length, sampleRate);
        const data = buffer.getChannelData(0);

        let lp1 = 0, lp2 = 0;
        for (let i = 0; i < length; i++) {
            const t = i / sampleRate;
            const white = Math.random() * 2 - 1;
            lp1 += 0.09 * (white - lp1);
            lp2 += 0.09 * (lp1 - lp2);

            const motor = 0.08 * Math.sin(2 * Math.PI * 60 * t) + 0.05 * Math.sin(2 * Math.PI * 120 * t);
            data[i] = Math.tanh((lp2 * 2.4 + motor) * 1.1) * 0.80;
        }
        const fadeLen = Math.floor(sampleRate * 0.5);
        for (let i = 0; i < fadeLen; i++) {
            const w = i / fadeLen;
            data[i] = data[i] * w + data[length - fadeLen + i] * (1 - w);
        }
        return buffer;
    }

    /**
     * Generates a 25-second Warm Hearth Fire Buffer
     * Velvety low hearth warmth + clearly audible, natural wood crackles & pops (zero knocking)
     */
    _createHearthFireBuffer(ctx) {
        const sampleRate = ctx.sampleRate;
        const duration = 25;
        const length = sampleRate * duration;
        const buffer = ctx.createBuffer(1, length, sampleRate);
        const data = buffer.getChannelData(0);

        const cHearthBase = 1 - Math.exp((-2 * Math.PI * 135) / sampleRate);  // Soft, dark hearth glow (~135 Hz)
        const cWoodSnap   = 1 - Math.exp((-2 * Math.PI * 1350) / sampleRate); // Crisp, natural wood crackle (~1.35 kHz)

        let airDrift = 0.4, airSmooth = 0.4;
        let bed1 = 0, bed2 = 0;

        let clusterRemaining = 0;
        let clusterGain = 0;
        let snapEnv = 0;
        let popEnv = 0;
        let popCooldown = Math.floor(sampleRate * 0.25);

        let snapLp1 = 0, snapLp2 = 0, prevWhite = 0;

        const snapDecay = Math.exp(-1.0 / (sampleRate * 0.0018)); // 1.8ms crisp bark crackle
        const popDecay  = Math.exp(-1.0 / (sampleRate * 0.0036)); // 3.6ms fuller moisture pop (no 340Hz knock)

        for (let i = 0; i < length; i++) {
            const white = Math.random() * 2 - 1;

            // Soft, unhurried low-frequency hearth warmth
            airDrift += 0.00010 * (white - (airDrift - 0.4));
            airSmooth += 0.00025 * (Math.max(0.22, Math.min(0.65, airDrift)) - airSmooth);

            bed1 += cHearthBase * (white * airSmooth - bed1);
            bed2 += cHearthBase * (bed1 - bed2);
            const softHearthBed = bed2 * 1.9;

            // Natural irregular clusters of wood-fiber crackles
            if (clusterRemaining <= 0 && Math.random() < (1.15 / sampleRate)) {
                clusterRemaining = Math.floor(sampleRate * (0.18 + Math.random() * 0.60));
                clusterGain = 0.45 + 0.55 * Math.random();
            }
            if (clusterRemaining > 0) {
                clusterRemaining--;
                if (Math.random() < (11.0 / sampleRate)) {
                    snapEnv = Math.max(snapEnv, clusterGain * (0.35 + 0.65 * Math.pow(Math.random(), 1.5)));
                }
            }

            // Isolated medium crackles (~1.8/sec)
            if (Math.random() < (1.8 / sampleRate)) {
                snapEnv = Math.max(snapEnv, 0.30 + 0.65 * Math.pow(Math.random(), 1.6));
            }

            // Distinct, fuller wood-moisture pops (~1.3/sec, using the clean 1.35kHz band so there's zero wood-knock)
            if (popCooldown > 0) {
                popCooldown--;
            } else if (Math.random() < (1.3 / sampleRate)) {
                popEnv = 0.45 + 0.55 * Math.pow(Math.random(), 1.4);
                popCooldown = Math.floor(sampleRate * (0.12 + Math.random() * 0.30));
            }

            snapEnv *= snapDecay;
            popEnv *= popDecay;

            // Band-shape into warm, natural wood crackle (compensating for filter attenuation)
            const diff = white - prevWhite;
            prevWhite = white;
            snapLp1 += cWoodSnap * (diff - snapLp1);
            snapLp2 += cWoodSnap * (snapLp1 - snapLp2);

            const woodCracklesAndPops = (snapEnv * 9.5 + popEnv * 12.5) * snapLp2;

            data[i] = Math.tanh((softHearthBed + woodCracklesAndPops) * 1.1) * 0.90;
        }

        // Seamless loop crossfade
        const fadeLen = Math.floor(sampleRate * 0.8);
        for (let i = 0; i < fadeLen; i++) {
            const w = i / fadeLen;
            data[i] = data[i] * w + data[length - fadeLen + i] * (1 - w);
        }
        return buffer;
    }

    /**
     * Builds the audio graph onto any BaseAudioContext (live AudioContext or OfflineAudioContext)
     */
    buildMixGraph(ctx, destination, selections, totalSeconds) {
        const compressor = ctx.createDynamicsCompressor();
        compressor.threshold.setValueAtTime(-10, 0);
        compressor.knee.setValueAtTime(12, 0);
        compressor.ratio.setValueAtTime(4, 0);
        compressor.attack.setValueAtTime(0.01, 0);
        compressor.release.setValueAtTime(0.25, 0);

        const masterGain = ctx.createGain();
        const startTime = ctx.currentTime || 0;
        const endTime = startTime + totalSeconds;

        masterGain.gain.setValueAtTime(0.0001, startTime);
        masterGain.gain.linearRampToValueAtTime(1.0, startTime + Math.min(0.15, totalSeconds / 2));
        if (totalSeconds > 0.5) {
            masterGain.gain.setValueAtTime(1.0, endTime - 0.4);
            masterGain.gain.linearRampToValueAtTime(0.0001, endTime);
        }

        compressor.connect(masterGain);
        masterGain.connect(destination);

        const catalogMap = new Map(SleepSoundEngine.getCatalog().map(item => [item.id, item]));
        const createdSources = [];

        for (const sel of selections) {
            const meta = catalogMap.get(sel.id);
            if (!meta) continue;

            const vol = Math.max(0, Math.min(100, Number(sel.volume) || 0)) / 100;
            if (vol <= 0) continue;

            const trackGain = ctx.createGain();
            // Deep wave oscillation: swells smoothly between 20% and 100% of selected volume
            const centerGain = meta.freq ? vol * 0.60 : vol;
            trackGain.gain.setValueAtTime(centerGain, startTime);
            trackGain.connect(compressor);

            if (meta.freq) {
                // Primary frequency oscillator
                const osc = ctx.createOscillator();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(meta.freq, startTime);
                osc.connect(trackGain);
                osc.start(startTime);
                osc.stop(endTime);
                createdSources.push(osc);

                // For low frequencies (< 250 Hz like 174 Hz), add warm octave overtones
                // so laptop and phone speakers reproduce the tone clearly
                if (meta.freq < 250) {
                    const overtone2 = ctx.createOscillator();
                    const overtone2Gain = ctx.createGain();
                    overtone2.type = 'sine';
                    overtone2.frequency.setValueAtTime(meta.freq * 2, startTime);
                    overtone2Gain.gain.setValueAtTime(0.32, startTime);
                    overtone2.connect(overtone2Gain);
                    overtone2Gain.connect(trackGain);
                    overtone2.start(startTime);
                    overtone2.stop(endTime);

                    const overtone3 = ctx.createOscillator();
                    const overtone3Gain = ctx.createGain();
                    overtone3.type = 'sine';
                    overtone3.frequency.setValueAtTime(meta.freq * 3, startTime);
                    overtone3Gain.gain.setValueAtTime(0.10, startTime);
                    overtone3.connect(overtone3Gain);
                    overtone3Gain.connect(trackGain);
                    overtone3.start(startTime);
                    overtone3.stop(endTime);

                    createdSources.push(overtone2, overtone3);
                }

                // Pronounced 9-second breathing wave LFO (swells intensity in and out)
                const lfo = ctx.createOscillator();
                lfo.type = 'sine';
                lfo.frequency.setValueAtTime(1 / 9.0, startTime);

                const lfoGain = ctx.createGain();
                lfoGain.gain.setValueAtTime(vol * 0.40, startTime);

                lfo.connect(lfoGain);
                lfoGain.connect(trackGain.gain);
                lfo.start(startTime);
                lfo.stop(endTime);
                createdSources.push(lfo);
            } else {
                const cacheKey = sel.id === 'thunderstorm'
                    ? `${ctx.sampleRate}:thunderstorm:${sel.rainIntensity ?? 65}:${sel.thunderIntensity ?? 60}`
                    : `${ctx.sampleRate}:${sel.id}`;

                let buf = this.bufferCache.get(cacheKey) || null;
                if (!buf) {
                    if (sel.id === 'cat_purr') buf = this._createCatPurrBuffer(ctx);
                    else if (sel.id === 'ocean_waves') buf = this._createOceanWavesBuffer(ctx);
                    else if (sel.id === 'thunderstorm') {
                        buf = this._createThunderstormBuffer(
                            ctx,
                            sel.rainIntensity ?? 65,
                            sel.thunderIntensity ?? 60
                        );
                    } else if (sel.id === 'brown_noise') buf = this._createBrownNoiseBuffer(ctx);
                    else if (sel.id === 'pink_noise') buf = this._createPinkNoiseBuffer(ctx);
                    else if (sel.id === 'box_fan') buf = this._createBoxFanBuffer(ctx);
                    else if (sel.id === 'hearth_fire') buf = this._createHearthFireBuffer(ctx);

                    if (buf) {
                        // Keep cache bounded to 20 buffers max
                        if (this.bufferCache.size >= 20) {
                            const firstKey = this.bufferCache.keys().next().value;
                            this.bufferCache.delete(firstKey);
                        }
                        this.bufferCache.set(cacheKey, buf);
                    }
                }

                if (buf) {
                    const src = ctx.createBufferSource();
                    src.buffer = buf;
                    src.loop = true;
                    src.connect(trackGain);
                    src.start(startTime);
                    src.stop(endTime);
                    createdSources.push(src);
                }
            }

        }

        return { masterGain, compressor, createdSources };
    }

    async play(selections, totalSeconds, onEndedCallback) {
        this.stop(true);
        if (!this.ctx) {
            this.ctx = new (window.AudioContext || window.webkitAudioContext)();
        }
        if (this.ctx.state === 'suspended') {
            await this.ctx.resume();
        }

        const graph = this.buildMixGraph(this.ctx, this.ctx.destination, selections, totalSeconds);
        this.masterGain = graph.masterGain;
        this.compressor = graph.compressor;
        this.activeNodes = graph.createdSources;
        this.isPlaying = true;

        this.stopTimeout = setTimeout(() => {
            this.stop(true);
            if (typeof onEndedCallback === 'function') onEndedCallback();
        }, totalSeconds * 1000 + 100);
    }

    stop(immediate = false) {
        if (this.stopTimeout) {
            clearTimeout(this.stopTimeout);
            this.stopTimeout = null;
        }
        if (this.cleanupTimeout) {
            clearTimeout(this.cleanupTimeout);
            this.cleanupTimeout = null;
        }
        if (!this.isPlaying || !this.ctx) {
            this._cleanupNodes();
            this.isPlaying = false;
            return;
        }

        const now = this.ctx.currentTime;
        if (!immediate && this.masterGain) {
            try {
                this.masterGain.gain.cancelScheduledValues(now);
                this.masterGain.gain.setValueAtTime(this.masterGain.gain.value, now);
                this.masterGain.gain.linearRampToValueAtTime(0.0001, now + 0.08);
            } catch (e) {}
            const nodesToStop = this.activeNodes.slice();
            this.activeNodes = [];
            this.cleanupTimeout = setTimeout(() => {
                for (const node of nodesToStop) {
                    try { node.stop(); } catch (e) {}
                    try { node.disconnect(); } catch (e) {}
                }
                this.cleanupTimeout = null;
            }, 100);
        } else {
            this._cleanupNodes();
        }
        this.isPlaying = false;
    }

    _cleanupNodes() {
        for (const node of this.activeNodes) {
            try { node.stop(); } catch (e) {}
            try { node.disconnect(); } catch (e) {}
        }
        this.activeNodes = [];
    }


    stop(immediate = false) {
        if (this.stopTimeout) {
            clearTimeout(this.stopTimeout);
            this.stopTimeout = null;
        }
        if (!this.isPlaying || !this.ctx) {
            this.isPlaying = false;
            return;
        }

        const now = this.ctx.currentTime;
        if (!immediate && this.masterGain) {
            try {
                this.masterGain.gain.cancelScheduledValues(now);
                this.masterGain.gain.setValueAtTime(this.masterGain.gain.value, now);
                this.masterGain.gain.linearRampToValueAtTime(0.0001, now + 0.08);
            } catch (e) {}
            setTimeout(() => this._cleanupNodes(), 100);
        } else {
            this._cleanupNodes();
        }
        this.isPlaying = false;
    }

    _cleanupNodes() {
        for (const node of this.activeNodes) {
            try { node.stop(); } catch (e) {}
            try { node.disconnect(); } catch (e) {}
        }
        this.activeNodes = [];
    }

    /**
     * Renders the exact user sound mix offline into a compact 16 kHz Mono WAV Blob
     * with embedded RIFF LIST/INFO metadata watermark tags.
     */
    async renderDownloadWav(selections, totalSeconds, onProgress) {
        const maxExportSeconds = 3600;
        const clampedSeconds = Math.min(totalSeconds, maxExportSeconds);

        if (typeof onProgress === 'function') onProgress('Synthesizing audio mix...');

        let exportRate = 16000;
        let offlineCtx;
        try {
            offlineCtx = new OfflineAudioContext(1, Math.floor(exportRate * clampedSeconds), exportRate);
        } catch (e) {
            exportRate = 22050;
            offlineCtx = new OfflineAudioContext(1, Math.floor(exportRate * clampedSeconds), exportRate);
        }

        this.buildMixGraph(offlineCtx, offlineCtx.destination, selections, clampedSeconds);

        const renderedBuffer = await offlineCtx.startRendering();
        if (typeof onProgress === 'function') onProgress('Embedding metadata & packaging file...');

        const channelData = renderedBuffer.getChannelData(0);
        const catalogMap = new Map(SleepSoundEngine.getCatalog().map(item => [item.id, item]));

        const mixSummary = selections.map(s => {
            const meta = catalogMap.get(s.id);
            const label = (meta ? meta.name : s.id).replace(/[^\x20-\x7E]/g, '-');
            if (s.id === 'thunderstorm') {
                return `${label} (${s.volume}%, Rain:${s.rainIntensity}%, Thunder:${s.thunderIntensity}%)`;
            }
            return `${label} (${s.volume}%)`;
        }).join(' + ');

        const metadata = {
            INAM: `Custom Sleep Mix (${clampedSeconds}s)`,
            IART: 'GeoHitch Sleep Soundscape',
            IPRD: 'GeoHitch Sleep Mixer (geohitch.com)',
            ICRD: new Date().toISOString().slice(0, 10),
            ISFT: 'GeoHitch WebAudio Synthesizer v1.3',
            ICMT: `Generated at https://geohitch.com | Duration: ${clampedSeconds}s | Mix: ${mixSummary}`
        };

        return this._encodeWavWithMetadata(channelData, exportRate, metadata);
    }


    /**
     * Encodes Float32 PCM samples into a 16-bit Mono WAV Blob with a standard RIFF LIST/INFO chunk
     */
    _encodeWavWithMetadata(samples, sampleRate, metadata) {
        // Build RIFF INFO subchunks (each padded to an even byte boundary)
        const encoder = new TextEncoder();
        const infoChunks = [];
        let infoPayloadSize = 4; // 'INFO'

        for (const [tag, value] of Object.entries(metadata)) {
            if (!value || tag.length !== 4) continue;
            const rawBytes = encoder.encode(String(value) + '\0');
            const paddedLen = rawBytes.length + (rawBytes.length % 2);
            const chunk = new Uint8Array(8 + paddedLen);
            chunk.set(encoder.encode(tag), 0);
            new DataView(chunk.buffer).setUint32(4, rawBytes.length, true);
            chunk.set(rawBytes, 8);
            infoChunks.push(chunk);
            infoPayloadSize += chunk.length;
        }

        const dataSize = samples.length * 2;
        const totalSize = 44 + dataSize + 8 + infoPayloadSize;
        const buffer = new ArrayBuffer(totalSize);
        const view = new DataView(buffer);
        const outBytes = new Uint8Array(buffer);

        const writeStr = (offset, str) => {
            for (let i = 0; i < str.length; i++) {
                view.setUint8(offset + i, str.charCodeAt(i));
            }
        };

        // Standard 44-byte RIFF/WAVE/fmt/data header
        writeStr(0, 'RIFF');
        view.setUint32(4, totalSize - 8, true);
        writeStr(8, 'WAVE');
        writeStr(12, 'fmt ');
        view.setUint32(16, 16, true);
        view.setUint16(20, 1, true); // PCM
        view.setUint16(22, 1, true); // Mono
        view.setUint32(24, sampleRate, true);
        view.setUint32(28, sampleRate * 2, true);
        view.setUint16(32, 2, true);
        view.setUint16(34, 16, true);
        writeStr(36, 'data');
        view.setUint32(40, dataSize, true);

        // Write 16-bit PCM audio samples
        let offset = 44;
        for (let i = 0; i < samples.length; i++, offset += 2) {
            const s = Math.max(-1, Math.min(1, samples[i]));
            view.setInt16(offset, s < 0 ? s * 0x8000 : s * 0x7FFF, true);
        }

        // Append RIFF LIST/INFO metadata chunk
        writeStr(offset, 'LIST');
        view.setUint32(offset + 4, infoPayloadSize, true);
        writeStr(offset + 8, 'INFO');
        offset += 12;

        for (const chunk of infoChunks) {
            outBytes.set(chunk, offset);
            offset += chunk.length;
        }

        return new Blob([buffer], { type: 'audio/wav' });
    }

}


