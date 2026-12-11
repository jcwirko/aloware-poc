import { createLocalAudioTrack, Room, RoomEvent, Track } from 'livekit-client';

const demo = document.querySelector('#voice-demo');

if (demo) {
    const start = document.querySelector('#voice-start');
    const end = document.querySelector('#voice-end');
    const mute = document.querySelector('#voice-mute');
    const enableAudio = document.querySelector('#voice-enable-audio');
    const status = document.querySelector('#voice-status');
    const error = document.querySelector('#voice-error');
    const timer = document.querySelector('#voice-timer');
    const messages = document.querySelector('#voice-messages');
    const empty = document.querySelector('#voice-empty');
    const audio = document.querySelector('#voice-audio');
    const segments = new Map();
    let activeRoom = null;
    let latestAttempt = null;
    let ending = false;
    let timerId = null;
    let readyTimeout = null;
    let deadline = 0;
    let microphone = null;
    let setupTimeout = null;
    let setupAbort = null;

    function showError(message) {
        error.textContent = message;
        error.hidden = false;
    }

    function resetControls(room) {
        if (activeRoom !== room) return;
        clearInterval(timerId);
        clearTimeout(readyTimeout);
        clearTimeout(setupTimeout);
        setupAbort?.abort();
        setupAbort = null;
        microphone?.stop();
        microphone = null;
        activeRoom = null;
        start.disabled = false;
        end.disabled = true;
        mute.disabled = true;
        mute.textContent = 'Mute microphone';
        mute.setAttribute('aria-pressed', 'false');
        enableAudio.hidden = true;
        audio.replaceChildren();
        demo.classList.remove('is-speaking');
        status.textContent = ending ? 'Conversation ended' : 'Disconnected';
        timer.textContent = 'Up to 3 minutes per conversation';
    }

    function updateAgentState(participant) {
        const state = participant.attributes?.['lk.agent.state'];
        if (!state) return;
        if (['listening', 'thinking', 'speaking'].includes(state)) clearTimeout(readyTimeout);
        status.textContent = { listening: 'Listening to you', thinking: 'Thinking', speaking: 'Speaking', initializing: 'Preparing the assistant' }[state] ?? 'Connected';
        demo.classList.toggle('is-speaking', state === 'speaking');
    }

    start.addEventListener('click', async () => {
        if (start.disabled) return;
        if (!navigator.mediaDevices?.getUserMedia) {
            showError('Microphone access requires localhost or HTTPS and a supported browser.');
            return;
        }

        start.disabled = true;
        error.hidden = true;
        messages.replaceChildren();
        segments.clear();
        empty.hidden = false;
        ending = false;
        status.textContent = 'Connecting';
        const room = new Room();
        activeRoom = room;
        latestAttempt = room;
        let setupTimedOut = false;
        end.disabled = false;
        const abort = new AbortController();
        setupAbort = abort;
        const stillActive = () => activeRoom === room && !abort.signal.aborted;
        const requireActive = () => {
            if (!stillActive()) throw new DOMException('Connection canceled', 'AbortError');
        };
        setupTimeout = setTimeout(() => {
            if (!stillActive()) return;
            setupTimedOut = true;
            showError(`Connection timed out during: ${status.textContent}. Check microphone permission and LiveKit ports 7880, 7881, and 7882.`);
            abort.abort();
            void room.disconnect().finally(() => resetControls(room));
        }, 45000);
        room.on(RoomEvent.Disconnected, () => resetControls(room));
        room.on(RoomEvent.TrackSubscribed, (track) => {
            if (activeRoom === room && track.kind === Track.Kind.Audio) audio.append(track.attach());
        });
        room.on(RoomEvent.TrackUnsubscribed, (track) => track.detach().forEach((element) => element.remove()));
        room.on(RoomEvent.AudioPlaybackStatusChanged, () => { enableAudio.hidden = room.canPlaybackAudio; });
        room.on(RoomEvent.ParticipantConnected, (participant) => { if (activeRoom === room) updateAgentState(participant); });
        room.on(RoomEvent.ParticipantAttributesChanged, (_attributes, participant) => { if (activeRoom === room) updateAgentState(participant); });
        room.on(RoomEvent.ParticipantDisconnected, () => {
            if (activeRoom === room && !ending) {
                showError('The assistant left the conversation. Check the agent logs if this was unexpected.');
                void room.disconnect();
            }
        });
        room.on(RoomEvent.TranscriptionReceived, (updates, participant) => {
            if (activeRoom !== room) return;
            for (const segment of updates) {
                const key = `${participant?.identity}:${segment.id}`;
                let entry = segments.get(key);
                if (!entry) {
                    entry = document.createElement('li');
                    const speaker = document.createElement('strong');
                    speaker.textContent = participant?.identity === room.localParticipant.identity ? 'You' : 'Assistant';
                    const text = document.createElement('p');
                    entry.append(speaker, text);
                    segments.set(key, entry);
                    messages.append(entry);
                }
                entry.querySelector('p').textContent = segment.text;
                empty.hidden = true;
            }
        });

        try {
            // Start playback during the click gesture; expose a second button
            // below if the browser still requires an explicit playback gesture.
            await room.startAudio();
            requireActive();
            // Resolve microphone permission before joining a room or starting
            // any provider session. Never leave an unpublished track running.
            status.textContent = 'Waiting for microphone permission';
            const track = await createLocalAudioTrack({ echoCancellation: true, noiseSuppression: true });
            if (!stillActive()) { track.stop(); return; }
            microphone = track;
            status.textContent = 'Requesting a voice session';
            const response = await fetch(demo.dataset.sessionUrl, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: abort.signal,
            });
            if (!response.ok) throw new Error(response.status === 429 ? 'Too many attempts. Please wait a minute.' : 'The voice demo is unavailable. Check the backend configuration.');
            const { data } = await response.json();
            requireActive();
            status.textContent = 'Connecting audio to LiveKit';
            await room.connect(data.server_url, data.token, { peerConnectionTimeout: 15000, websocketTimeout: 10000, maxRetries: 0 });
            requireActive();
            status.textContent = 'Publishing microphone';
            await room.localParticipant.publishTrack(microphone, { source: Track.Source.Microphone });
            if (activeRoom !== room) return;
            clearTimeout(setupTimeout);
            end.disabled = false;
            mute.disabled = false;
            status.textContent = 'Waiting for the assistant';
            readyTimeout = setTimeout(() => {
                if (activeRoom === room) {
                    showError('The assistant could not start. Check the agent logs, API key, and model quota.');
                    void room.disconnect();
                }
            }, 30000);
            room.remoteParticipants.forEach(updateAgentState);
            deadline = Date.now() + data.max_duration_seconds * 1000;
            timerId = setInterval(() => {
                const remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
                timer.textContent = `${Math.floor(remaining / 60)}:${String(remaining % 60).padStart(2, '0')} remaining`;
                if (remaining === 0) { ending = true; void room.disconnect(); }
            }, 250);
        } catch (failure) {
            // The SDK can emit Disconnected before rejecting connect(). Retain
            // this attempt's error while ignoring cancellation or a newer call.
            if (latestAttempt !== room || ending || setupTimedOut) return;
            const microphoneDenied = failure.name === 'NotAllowedError';
            const mediaFailed = /pc connection|peer connection|ice connection/i.test(failure.message ?? '');
            const message = microphoneDenied
                ? 'Microphone permission was denied. Allow it in your browser and try again.'
                : mediaFailed
                    ? 'WebRTC audio could not connect to LiveKit. The server answered, but media negotiation failed. Check UDP port 7882, TCP port 7881, and the server ICE candidates.'
                    : failure.message || 'Connection failed. Check that LiveKit and the Python agent are running.';
            showError(message);
            await room.disconnect();
            resetControls(room);
        }
    });

    end.addEventListener('click', async () => {
        ending = true;
        end.disabled = true;
        const room = activeRoom;
        if (room) {
            setupAbort?.abort();
            await room.disconnect();
            resetControls(room);
        }
    });

    mute.addEventListener('click', async () => {
        const room = activeRoom;
        if (!room) return;
        mute.disabled = true;
        try {
            const enable = !room.localParticipant.isMicrophoneEnabled;
            await room.localParticipant.setMicrophoneEnabled(enable);
            mute.textContent = enable ? 'Mute microphone' : 'Unmute microphone';
            mute.setAttribute('aria-pressed', String(!enable));
        } catch {
            showError('Could not change the microphone state.');
        } finally { if (activeRoom === room) mute.disabled = false; }
    });

    enableAudio.addEventListener('click', () => {
        activeRoom?.startAudio().catch(() => showError('Audio playback is blocked by the browser.'));
    });

    window.addEventListener('pagehide', () => { void activeRoom?.disconnect(); });
}
