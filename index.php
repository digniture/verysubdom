<?php
/**
* pwa.cx Free Subdomain Manager — Single-file PHP MVP
* Hosting target: Hostinger shared hosting (PHP 8.1+), MySQL
* DNS provider: Cloudflare (Zone: pwa.cx)
*
* Features
* - User signup / login (email + password)
* - Each user is assigned exactly one root subdomain: <handle>.pwa.cx
* - Users can CRUD DNS records limited to their subdomain (A, AAAA, CNAME, TXT)
* - Server-side enforcement that record names must be inside user's subdomain
* - Cloudflare API integration with minimal scopes (Zone.DNS edit + Zone read)
* - Basic CSRF protection & input validation
*
* QUICK START
* 1) Create MySQL DB, import schema below.
* 2) Create a Cloudflare API token scoped to the single Zone of pwa.cx with Zone.DNS:Edit and Zone:Read.
* 3) Fill CONFIG section with DB creds, Cloudflare token, Zone ID.
* 4) Upload this single file to /public_html or your app folder on Hostinger.
* 5) Visit /?route=install to create the first admin user (disable route after!).
*
* SECURITY NOTES (read!)
* - The app enforces that users can only manage records under <handle>.pwa.cx.
* - It prevents edits of apex pwa.cx and other users' subdomains.
* - Turn off `?route=install` after initial setup by setting INSTALL_ENABLED=false.
* - For production, put this behind HTTPS and add Hostinger WAF or Cloudflare Turnstile on forms.
*/


// ===================== CONFIG ===================== //
const APP_NAME = 'pwa.cx Subdomain Manager';
const BASE_DOMAIN = 'pwa.cx'; // your Cloudflare zone root
const INSTALL_ENABLED = true; // set to false after first run!


// --- Database (Hostinger) --- //
const DB_HOST = 'localhost';
const DB_NAME = 'your_db_name';
const DB_USER = 'your_db_user';
const DB_PASS = 'your_db_password';


// --- Cloudflare API --- //
const CF_API_BASE = 'https://api.cloudflare.com/client/v4';
const CF_API_TOKEN = 'cf_api_token_here'; // create restricted token
const CF_ZONE_ID = 'your_zone_id_here'; // Zone ID for pwa.cx


// ================== END CONFIG ==================== //


session_start();
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');


// --------- Utilities --------- //
function db() {
static $mysqli = null;
if ($mysqli === null) {
$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($mysqli->connect_errno) { http_response_code(500); exit('DB connection failed'); }
$mysqli->set_charset('utf8mb4');
}
return $mysqli;
}
function q($sql, $params = [], $types = '') {
$stmt = db()->prepare($sql);
if (!$stmt) { http_response_code(500); exit('SQL error'); }
if ($params) {
if (!$types) { // infer types
foreach ($params as $p) { $types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's'); }
}
$stmt->bind_param($types, ...$params);
}
$stmt->execute();
return $stmt;
}
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function redirect($path) { header('Location: ' . $path); exit; }
function json($obj, $code=200) { http_response_code($code); header('Content-Type: application/json'); echo json_encode($obj); exit; }
function csrf_token() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_ok($token) { return isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)$token); }
