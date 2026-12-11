import assert from 'node:assert/strict';
import { test } from 'node:test';

let moduleNumber = 0;

function deferred() {
    let resolve;
    let reject;
    const promise = new Promise((done, fail) => { resolve = done; reject = fail; });
    return { promise, resolve, reject };
}

async function loadDemo(context, { microphone, connect = async () => {}, disconnect = () => {} }) {
    const nodes = new Map();
    for (const name of ['demo', 'start', 'end', 'mute', 'enable-audio', 'status', 'error', 'timer', 'messages', 'empty', 'audio']) {
        nodes.set(`#voice-${name}`, {
            disabled: ['end', 'mute'].includes(name),
            hidden: true,
            textContent: '',
            dataset: { sessionUrl: '/api/v1/demo/sessions' },
            classList: { remove() {}, toggle() {} },
            events: new Map(),
            addEventListener(name, callback) { this.events.set(name, callback); },
            setAttribute() {},
            replaceChildren() {},
            append() {},
            click() { return this.disabled ? undefined : this.events.get('click')?.(); },
        });
    }
    const rooms = [];
    const requests = [];
    class FakeRoom {
        constructor() {
            rooms.push(this);
            this.events = new Map();
            this.remoteParticipants = new Map();
            this.disconnects = 0;
            this.connects = 0;
            this.localParticipant = { publishTrack: async () => {}, identity: 'visitor' };
        }
        on(name, callback) { this.events.set(name, callback); return this; }
        async startAudio() {}
        async connect(...args) { this.connects++; return connect.call(this, ...args); }
        async disconnect() { this.disconnects++; this.events.get('Disconnected')?.(); disconnect(); }
    }
    context.mock.module('livekit-client', {
        namedExports: {
            createLocalAudioTrack: () => microphone,
            Room: FakeRoom,
            RoomEvent: Object.fromEntries(['Disconnected', 'TrackSubscribed', 'TrackUnsubscribed', 'AudioPlaybackStatusChanged', 'ParticipantConnected', 'ParticipantAttributesChanged', 'ParticipantDisconnected', 'TranscriptionReceived'].map((event) => [event, event])),
            Track: { Kind: { Audio: 'audio' }, Source: { Microphone: 'microphone' } },
        },
    });
    for (const [name, value] of Object.entries({
        document: { querySelector: (selector) => nodes.get(selector) },
        window: { addEventListener() {} },
        navigator: { mediaDevices: { getUserMedia() {} } },
        fetch: async (...args) => {
            requests.push(args);
            return { ok: true, json: async () => ({ data: { server_url: 'ws://localhost:7880', token: 'test-token', max_duration_seconds: 180 } }) };
        },
    })) {
        const previous = Object.getOwnPropertyDescriptor(globalThis, name);
        Object.defineProperty(globalThis, name, { configurable: true, writable: true, value });
        context.after(() => previous ? Object.defineProperty(globalThis, name, previous) : delete globalThis[name]);
    }
    context.mock.timers.enable({ apis: ['setTimeout', 'setInterval'] });
    await import(`../../resources/js/voice.js?case=${moduleNumber++}`);
    return { nodes, rooms, requests };
}

test('cancels setup before microphone permission resolves and stops the late track without joining a room', async (context) => {
    const pendingMicrophone = deferred();
    let stops = 0;
    const { nodes, rooms, requests } = await loadDemo(context, { microphone: pendingMicrophone.promise });
    const starting = nodes.get('#voice-start').click();
    await Promise.resolve();
    await Promise.resolve();
    const couldCancel = !nodes.get('#voice-end').disabled;

    await nodes.get('#voice-end').click();
    pendingMicrophone.resolve({ stop() { stops++; } });
    await starting;

    assert.equal(couldCancel, true, 'End must remain available while microphone permission is pending');
    assert.equal(stops, 1, 'A track received after cancellation must be stopped');
    assert.equal(requests.length, 0, 'Cancellation must not create a provider session');
    assert.equal(rooms[0].connects, 0, 'Cancellation must not join LiveKit');
    assert.equal(nodes.get('#voice-start').disabled, false);
    assert.equal(nodes.get('#voice-end').disabled, true);
});

test('cleans up the microphone after a media connection failure and displays actionable WebRTC guidance', async (context) => {
    let stops = 0;
    const { nodes, rooms } = await loadDemo(context, {
        microphone: Promise.resolve({ stop() { stops++; } }),
        connect: async function () {
            this.events.get('Disconnected')?.();
            throw new Error('could not establish pc connection');
        },
    });

    await nodes.get('#voice-start').click();

    assert.equal(stops, 1);
    assert.ok(rooms[0].disconnects > 0);
    assert.equal(nodes.get('#voice-start').disabled, false);
    assert.equal(nodes.get('#voice-end').disabled, true);
    assert.equal(nodes.get('#voice-error').hidden, false);
    assert.match(nodes.get('#voice-error').textContent, /WebRTC/i);
    assert.match(nodes.get('#voice-error').textContent, /Chrome|ports|7881|7882/i);
});

test('ends stalled LiveKit setup after forty-five seconds and releases the microphone', async (context) => {
    const connecting = deferred();
    const connectedStage = deferred();
    let stops = 0;
    const { nodes, rooms, requests } = await loadDemo(context, {
        microphone: Promise.resolve({ stop() { stops++; } }),
        connect: () => { connectedStage.resolve(); return connecting.promise; },
        disconnect: () => connecting.reject(new Error('Connection canceled')),
    });
    const starting = nodes.get('#voice-start').click();
    await connectedStage.promise;
    assert.equal(nodes.get('#voice-status').textContent, 'Connecting audio to LiveKit');

    context.mock.timers.tick(44999);
    assert.equal(rooms[0].disconnects, 0, 'Setup remains active before the total deadline');
    context.mock.timers.tick(1);
    await starting;

    assert.ok(rooms[0].disconnects > 0);
    assert.equal(stops, 1);
    assert.equal(nodes.get('#voice-start').disabled, false);
    assert.equal(nodes.get('#voice-end').disabled, true);
    assert.equal(nodes.get('#voice-error').hidden, false);
    assert.match(nodes.get('#voice-error').textContent, /timed out/i);
    assert.match(nodes.get('#voice-error').textContent, /Connecting audio to LiveKit/);
    assert.equal(requests[0][1].signal.aborted, true);
});
