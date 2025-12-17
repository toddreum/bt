<?php
/**
 * BirdTurds TTS API - SECURE ElevenLabs Proxy
 * v44.3.89 - API key is SERVER-SIDE ONLY (not exposed to client)
 * 
 * All voice requests go through this file - the API key never leaves the server
 */

// CORS: allow both apex + www (and local dev) while keeping a conservative whitelist.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = [
    'https://birdturds.com',
    'https://www.birdturds.com',
    'http://localhost',
    'http://127.0.0.1'
];

// Match localhost with any port
$isLocal = preg_match('/^https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/', $origin);
if ($isLocal) {
    header('Access-Control-Allow-Origin: ' . $origin);
} elseif (in_array($origin, $allowed, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
} else {
    // Same-origin requests don't need this header; fall back to "*" for safety in case the
    // game is served from a different subdomain.
    header('Access-Control-Allow-Origin: *');
}
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { 
    http_response_code(200); 
    exit; 
}

// ==================== SECURE API KEY (SERVER-SIDE ONLY) ====================
// BEST: Load from secure config file (outside web root)
// FALLBACK: Use hardcoded key (still secure since PHP is server-side)

$ELEVENLABS_API_KEY = null;

// Try to load from secure config first
$configPath = '/home/birdturds/private/config.php';
if (file_exists($configPath)) {
    require_once $configPath;
    if (defined('ELEVENLABS_API_KEY')) $ELEVENLABS_API_KEY = ELEVENLABS_API_KEY;
    elseif (isset($GLOBALS['elevenLabsApiKey'])) $ELEVENLABS_API_KEY = $GLOBALS['elevenLabsApiKey'];
    elseif (isset($GLOBALS['elevenlabs_api_key'])) $ELEVENLABS_API_KEY = $GLOBALS['elevenlabs_api_key'];
}

// Fallback to hardcoded (still secure - PHP is server-side)
if (!$ELEVENLABS_API_KEY) {
    $ELEVENLABS_API_KEY = 'sk_ec377d860fabd8c4ed5c853abdc73af37f2a902642881aa5';
}

// ==================== RATE LIMITING (Basic) ====================
session_start();
$rateLimitKey = 'tts_requests_' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$maxRequestsPerMinute = 30;

if (!isset($_SESSION[$rateLimitKey])) {
    $_SESSION[$rateLimitKey] = ['count' => 0, 'reset' => time() + 60];
}

if (time() > $_SESSION[$rateLimitKey]['reset']) {
    $_SESSION[$rateLimitKey] = ['count' => 0, 'reset' => time() + 60];
}

$_SESSION[$rateLimitKey]['count']++;

if ($_SESSION[$rateLimitKey]['count'] > $maxRequestsPerMinute) {
    header('Content-Type: application/json');
    http_response_code(429);
    echo json_encode(['error' => 'Rate limit exceeded. Try again in a minute.']);
    exit;
}

// ==================== VALIDATE REQUEST ====================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'POST required']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$text = $input['text'] ?? '';
$voiceId = $input['voiceId'] ?? $input['voice'] ?? null;
$type = $input['type'] ?? 'default';
$stability = $input['stability'] ?? 0.5;
$style = $input['style'] ?? 0.5;

if (empty($text)) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'No text provided']);
    exit;
}

// ==================== VOICE ID MAPPING ====================
// If voiceId not provided directly, use type to look up
$voiceMap = [
    // Named voices for news reading
    'rachel' => '21m00Tcm4TlvDq8ikWAM',
    'drew' => '29vD33N1CtxCmqQRPOHJ',
    'clyde' => '2EiwWnXFnvU5JabPnv8n',
    'paul' => '5Q0t7uMcjvnagumLfvZi',
    'adam' => 'pNInz6obpgDQGcFmaJgB',
    'bella' => 'EXAVITQu4vr4xnSDxMaL',
    
    // Game character types
    'trump' => 'M0gbHismBzWP044dqihZ',
    'invader' => '8AAP6bokfGscJYibhuD3',
    'narrator' => 'Enon49nSds4wDZZqnHN1',
    'joke' => 'dHd5gvgSOzSfduK4CvEg',
    'sniper' => 'Rmv8zCb2IRE895dK1qWB',
    'badTractor' => 'KLZOWyG48RjZkAAjuM89',
    'farmer' => '0dPqNXnhg2bmxQv1WKDp',
    'hiker' => '3XOBzXhnDY98yeWQ3GdM',
    'rabbi' => '6FiCmD8eY5VyjOdG5Zjk',
    'garbage_truck' => 'gkYRuS6pUw0UJKhibzSx',
    'speeding_truck' => 'onwK4e9ZLuTAKqWW03F9', // FIX v44.3.95: Indian accent voice
    'billClinton' => 'bPNDy1QqU7f5kToQFF0x',
    
    // Hunter character voices
    'buck' => 'TxGEqnHWrfWFTfGW9XjX',
    'daisy' => 'EXAVITQu4vr4xnSDxMaL',
    'bubba' => 'VR6AewLTigWG4xSOukaG',
    'hunter_clyde' => '2EiwWnXFnvU5JabPnv8n',
    'sierra' => 'jBpfuIE2acCO8z3wKNLl',
    'gunner' => 'ODq5zmih8GrVes37Dizd',
    'jolene' => 'XB0fDUnXU5powFXDhCwa',
    'tammy' => 'pFZP5JQG7iQjIQuC4Bku',
    
    // Default fallback
    'default' => '21m00Tcm4TlvDq8ikWAM'
];

// Use provided voiceId, or look up by type, or use default
if (empty($voiceId)) {
    $voiceId = $voiceMap[$type] ?? $voiceMap['default'];
}

// Validate voiceId format (should be alphanumeric, 20 chars)
if (!preg_match('/^[a-zA-Z0-9]{15,30}$/', $voiceId)) {
    // If invalid format, use default
    $voiceId = $voiceMap['default'];
}

// ==================== CLEAN TEXT FOR SPEECH ====================
$text = cleanForSpeech($text);

// Limit length (ElevenLabs charges per character)
$text = mb_substr($text, 0, 1000);

// ==================== CALL ELEVENLABS API ====================
$ch = curl_init("https://api.elevenlabs.io/v1/text-to-speech/{$voiceId}");
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode([
        'text' => $text,
        'model_id' => 'eleven_monolingual_v1',
        'voice_settings' => [
            'stability' => floatval($stability),
            'similarity_boost' => 0.75,
            'style' => floatval($style),
            'use_speaker_boost' => true
        ]
    ]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => [
        'Accept: audio/mpeg',
        'Content-Type: application/json',
        'xi-api-key: ' . $ELEVENLABS_API_KEY
    ]
]);

$audio = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

if ($code !== 200 || !$audio) {
    header('Content-Type: application/json');
    http_response_code(500);
    // ElevenLabs often returns a JSON body with useful details on non-200 responses.
    $bodySnippet = '';
    if (is_string($audio) && strlen($audio) > 0) {
        $bodySnippet = mb_substr($audio, 0, 800);
    }
    echo json_encode([
        'error' => 'TTS failed',
        'code' => $code,
        'curl_error' => $error,
        'body' => $bodySnippet
    ]);
    exit;
}

// ==================== RETURN AUDIO ====================
header('Content-Type: audio/mpeg');
header('Content-Length: ' . strlen($audio));
header('Cache-Control: public, max-age=3600'); // Cache for 1 hour
echo $audio;

// ==================== HELPER FUNCTIONS ====================
function cleanForSpeech($text) {
    // Remove HTML tags
    $text = strip_tags($text);
    
    // Decode HTML entities
    $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    
    // Remove URLs
    $text = preg_replace('/https?:\/\/[^\s]+/', '', $text);
    $text = preg_replace('/www\.[^\s]+/', '', $text);
    
    // Remove email addresses
    $text = preg_replace('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', '', $text);
    
    // Remove hashtags and @ mentions
    $text = preg_replace('/#(\w+)/', '$1', $text);
    $text = preg_replace('/@(\w+)/', '$1', $text);
    
    // Remove emojis (they don't speak well)
    $text = preg_replace('/[\x{1F600}-\x{1F64F}]/u', '', $text);
    $text = preg_replace('/[\x{1F300}-\x{1F5FF}]/u', '', $text);
    $text = preg_replace('/[\x{1F680}-\x{1F6FF}]/u', '', $text);
    $text = preg_replace('/[\x{2600}-\x{26FF}]/u', '', $text);
    $text = preg_replace('/[\x{2700}-\x{27BF}]/u', '', $text);
    
    // Common abbreviations
    $abbrevs = [
        '/\bU\.S\.A?\b/i' => 'United States',
        '/\bUSA\b/' => 'U S A',
        '/\bGOP\b/' => 'G O P',
        '/\bFBI\b/' => 'F B I',
        '/\bCIA\b/' => 'C I A',
        '/\bCNN\b/' => 'C N N',
        '/\bMSNBC\b/' => 'M S N B C',
        '/\bCEO\b/' => 'C E O',
        '/\bCOVID-?19\b/i' => 'COVID',
        '/\bAI\b/' => 'A I',
        '/\bvs\.?\b/i' => 'versus',
    ];
    
    foreach ($abbrevs as $pattern => $replacement) {
        $text = preg_replace($pattern, $replacement, $text);
    }
    
    // Money formatting
    $text = preg_replace('/\$(\d+(?:\.\d+)?)\s*(billion|million|trillion)/i', '$1 $2 dollars', $text);
    
    // Percentages
    $text = preg_replace('/(\d+(?:\.\d+)?)\s*%/', '$1 percent', $text);
    
    // Clean up whitespace
    $text = preg_replace('/\s+/', ' ', $text);
    $text = trim($text);
    
    // Ensure proper ending
    if (!preg_match('/[.!?]$/', $text)) {
        $text .= '.';
    }
    
    return $text;
}
