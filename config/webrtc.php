<?php

// ICE servers used by browsers to connect video calls to each other.
// STUN alone works for most home and office networks. Add a TURN server (in .env) for strict firewalls.
return [
    'stun' => env('WEBRTC_STUN_URL', 'stun:stun.l.google.com:19302'),

    'turn_url' => env('WEBRTC_TURN_URL'),
    'turn_username' => env('WEBRTC_TURN_USERNAME'),
    'turn_credential' => env('WEBRTC_TURN_CREDENTIAL'),
];
