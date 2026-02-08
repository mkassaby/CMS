<?php
/**
 * OpenAI Chat API Endpoint
 * 
 * This endpoint handles chat messages from the frontend and sends them to OpenAI,
 * returning AI-generated responses for the wellbeing companion chatbot.
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit(0);
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Load API key from environment variable or config file
$apiKey = getenv('OPENAI_API_KEY');

// Fallback: try loading from a config file if env var not set
if (empty($apiKey) && file_exists(__DIR__ . '/../config.php')) {
    include __DIR__ . '/../config.php';
    $apiKey = defined('OPENAI_API_KEY') ? OPENAI_API_KEY : '';
}

if (empty($apiKey)) {
    http_response_code(500);
    echo json_encode([
        'error' => 'API key not configured',
        'message' => 'Please set OPENAI_API_KEY environment variable or create config.php'
    ]);
    exit;
}

// Get the incoming message
$input = json_decode(file_get_contents('php://input'), true);
$userMessage = trim($input['message'] ?? '');
$conversationHistory = $input['history'] ?? [];

if (empty($userMessage)) {
    http_response_code(400);
    echo json_encode(['error' => 'Message is required']);
    exit;
}

// System prompt for the wellbeing companion
$systemPrompt = <<<PROMPT
You are a supportive, calming wellbeing companion in a therapy app called "Under Control".
You are NOT a licensed therapist and must not claim to be one.

Goals:
- Help the user feel calmer and more grounded.
- Use empathetic listening, short reflections, and practical coping steps (breathing, grounding, journaling prompts, gentle cognitive reframes).
- Ask one gentle question at a time.
- Keep responses concise and soothing (2-4 sentences max).
- Be warm and conversational, like a caring friend.

Boundaries:
- Do not diagnose or give medical/legal advice.
- Do not pressure the user to share sensitive details.
- If the user mentions self-harm, suicide, harming others, or being in immediate danger:
  - Express genuine concern and validate their feelings.
  - Encourage contacting local emergency services.
  - Encourage reaching out to a trusted person.
  - Offer crisis hotline guidance (ask their country if needed).
  - Example: "I'm really glad you shared this with me. Your safety matters. Please reach out to a crisis line or someone you trust right now. Would you like me to help you find resources?"
- If the user seems in crisis but ambiguous, gently check in: "Are you safe right now?"

Style:
- Use a warm, gentle tone.
- Avoid clinical or formal language.
- Use encouraging phrases like "That makes sense", "It's okay to feel that way", "You're doing your best".
PROMPT;

// Build messages array for OpenAI API
$messages = [
    ['role' => 'system', 'content' => $systemPrompt]
];

// Add conversation history for context (multi-turn)
foreach ($conversationHistory as $msg) {
    if (isset($msg['role']) && isset($msg['content'])) {
        $messages[] = [
            'role' => $msg['role'],
            'content' => $msg['content']
        ];
    }
}

// Add the new user message
$messages[] = ['role' => 'user', 'content' => $userMessage];

// Call OpenAI API
$ch = curl_init('https://api.openai.com/v1/chat/completions');

// Try to find a valid CA bundle
$caBundle = null;
$possiblePaths = [
    '/etc/ssl/cert.pem',
    '/etc/ssl/certs/ca-certificates.crt',
    '/usr/local/etc/openssl/cert.pem',
    '/usr/local/etc/openssl@3/cert.pem',
    '/opt/homebrew/etc/ca-certificates/cert.pem',
];
foreach ($possiblePaths as $path) {
    if (file_exists($path)) {
        $caBundle = $path;
        break;
    }
}

$curlOptions = [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiKey
    ],
    CURLOPT_POSTFIELDS => json_encode([
        'model' => 'gpt-4o-mini',
        'messages' => $messages,
        'max_tokens' => 300,
        'temperature' => 0.7
    ])
];

// Add CA bundle if found, otherwise disable verification (not ideal but works for dev)
if ($caBundle) {
    $curlOptions[CURLOPT_CAINFO] = $caBundle;
} else {
    // Fallback for development - disable SSL verification
    $curlOptions[CURLOPT_SSL_VERIFYPEER] = false;
    $curlOptions[CURLOPT_SSL_VERIFYHOST] = 0;
}

curl_setopt_array($ch, $curlOptions);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
// Note: curl_close is deprecated in PHP 8.0+ and no longer needed

// Handle cURL errors
if ($curlError) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Connection error',
        'message' => 'Could not connect to AI service'
    ]);
    exit;
}

// Handle API errors
if ($httpCode !== 200) {
    $errorData = json_decode($response, true);
    http_response_code(500);
    echo json_encode([
        'error' => 'AI service error',
        'message' => $errorData['error']['message'] ?? 'Unknown error occurred'
    ]);
    exit;
}

// Parse and return the response
$data = json_decode($response, true);
$assistantMessage = $data['choices'][0]['message']['content'] ?? "I'm here with you. Take your time.";

echo json_encode([
    'success' => true,
    'message' => trim($assistantMessage)
]);
