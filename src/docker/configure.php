<?php
// generates addr.json, auth.json and the served Emote Wall from environment variables

const DATA = '/var/www/data';
const WALL_CUSTOM = '/wall/EmoteWall.html';
const WALL_STOCK = '/wall/emotes.html';
const WALL_OUT = '/var/www/html/index.html';

function env(string $name, string $default = ''): string
{
	$v = trim((string)getenv($name));
	return $v === '' ? $default : $v;
}

function warn(string $msg): void
{
	fwrite(STDERR, "[emote-wall] $msg\n");
}

function originOf(string $url): ?string
{
	$p = parse_url($url);
	if (!is_array($p) || !in_array($p['scheme'] ?? '', ['http', 'https'], true) || empty($p['host']))
		return null;
	return strtolower($p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : ''));
}

function writeJSON(string $path, array $data): void
{
	file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
	chmod($path, 0600);
	chown($path, 'www-data');
}

// GLOBAL_RETURN is what older versions of this image called it
$public = originOf(env('PUBLIC_URL', env('GLOBAL_RETURN', 'http://localhost:4200')));
if ($public === null)
{
	warn('PUBLIC_URL must look like https://emotes.example.com');
	exit(1);
}

$allow = [$public];
foreach (preg_split('/[\s,]+/', env('ALLOWED_ORIGINS'), -1, PREG_SPLIT_NO_EMPTY) as $o)
{
	$origin = $o === '*' ? '*' : originOf($o);
	if ($origin === null)
		warn("Ignoring invalid ALLOWED_ORIGINS entry: $o");
	else
		$allow[] = $origin;
}

$addr = json_decode(file_get_contents(DATA.'/example_addr.json'), true, 512, JSON_THROW_ON_ERROR);
$addr['global'] = [
	'host' => parse_url($public, PHP_URL_HOST),
	'home' => $public,
	'twitch' => "$public/t/login",
	'return' => $public,
	'allow' => $allow
];
// optional changes to addr.json, for example {"twitch": {"refresh": "http://..."}}
if (env('ADDR_OVERRIDES') !== '')
	$addr = array_replace_recursive($addr, json_decode(env('ADDR_OVERRIDES'), true, 512, JSON_THROW_ON_ERROR));
writeJSON(DATA.'/addr.json', $addr);

$id = env('TWITCH_CLIENT_ID');
$secret = env('TWITCH_CLIENT_SECRET');
if ($id === '' || $secret === '')
{
	warn('TWITCH_CLIENT_ID and TWITCH_CLIENT_SECRET must be set');
	exit(1);
}
writeJSON(DATA.'/auth.json', ['twitch' => ['client_id' => $id, 'client_secret' => $secret]]);

file_put_contents('/etc/apache2/conf-enabled/servername.conf', 'ServerName '.parse_url($public, PHP_URL_HOST)."\n");
file_put_contents(getenv('PHP_INI_DIR').'/conf.d/emote-wall-session.ini',
	'session.cookie_secure = '.(str_starts_with($public, 'https:') ? 'On' : 'Off')."\n");

$src = is_file(WALL_CUSTOM) ? WALL_CUSTOM : WALL_STOCK;
$wall = file_get_contents($src);

function rewrite(string $what, string $pattern, callable $fn): void
{
	global $wall;
	$out = preg_replace_callback($pattern, $fn, $wall, -1, $count);
	if ($out === null || $count === 0)
		warn("Couldn't find the $what in the Emote Wall; this version may not be fully supported");
	else
		$wall = $out;
}

// JSON strings are valid JS strings, and JSON_HEX_TAG keeps them from closing the <script>
$js = fn($v) => json_encode($v, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);

rewrite('server addresses', "~'https?://[^'/]+/(t/login|t/auth|t/helix/|login|feedback)(?:\\.php)?'~", fn($m) => $js("$public/$m[1]"));

// set the client ID, and hide the YouTube and Kick login buttons
$off = '';
foreach (['youtube', 'kick'] as $svc)
	$off .= "   if (cfg.$svc && !cfg.$svc.oauth && !cfg.$svc.channel)\n    cfg.$svc.oauth_refresh = null;\n";
rewrite('client ID', "~^   (const oauthClient = Object\\.freeze\\(\\{\\s*t: )'[^']*'~m", fn($m) => $off.'   '.$m[1].$js($id));

file_put_contents(WALL_OUT, $wall);

warn("Emote Wall: $public/ (from $src)");
warn("Redirect URL to register with Twitch: $public/t/login");
