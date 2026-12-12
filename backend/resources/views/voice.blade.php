<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aloware · Voice demo</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="voice-page">
    <main id="voice-demo" class="voice-shell" data-session-url="{{ url('/api/v1/demo/sessions') }}">
        <header class="voice-header"><span class="voice-brand">ALOWARE / LAB</span><span class="voice-badge">VOICE DEMO</span></header>
        <section class="voice-intro">
            <p class="voice-eyebrow">A conversation starts here</p>
            <h1>Your AI receptionist.<br>Ready to listen.</h1>
            <p>Talk naturally, interrupt, or change your mind. Check available meeting times in your timezone and confirm a reservation in our demo calendar.</p>
        </section>
        <section class="voice-call" aria-label="Conversation controls">
            <div class="voice-orb" aria-hidden="true"><span></span></div>
            <p id="voice-status" role="status" aria-live="polite">Ready when you are</p>
            <p id="voice-timer" class="voice-timer">Up to 3 minutes per conversation</p>
            <div class="voice-controls">
                <button id="voice-start" type="button" class="voice-primary">Start conversation</button>
                <button id="voice-mute" type="button" disabled aria-pressed="false">Mute microphone</button>
                <button id="voice-end" type="button" disabled>End conversation</button>
                <button id="voice-enable-audio" type="button" hidden>Enable speaker audio</button>
            </div>
            <p id="voice-error" role="alert" hidden></p>
            <p class="voice-note">You are speaking with an AI assistant. Use fictional details for this demo. Microphone access is required.</p>
        </section>
        <section class="voice-transcript" aria-labelledby="transcript-title">
            <div class="voice-transcript-header"><h2 id="transcript-title">Transcript</h2><span>LIVE</span></div>
            <p id="voice-empty">Your conversation will appear here.</p>
            <ol id="voice-messages" aria-live="polite" aria-relevant="additions text"></ol>
        </section>
        <div id="voice-audio" hidden></div>
        <footer>Aloware POC · LiveKit + Python · Browser voice</footer>
    </main>
</body>
</html>
