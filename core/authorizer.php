<?php

final class Authorizer
{
	private const BLOCKINGS_DIRECTORY          = 'blockings';
	private const BLOCKED_IPS_FILENAME         = 'blockings/blocked-ips.php';
	private const BLOCKED_USER_AGENTS_FILENAME = 'blockings/blocked-user-agents.php';
	private const BLOCKED_REQUESTS_FILENAME    = 'blockings/blocked-requests.php';
	
	private const RATE_LIMIT_WINDOW         = 10;
	private const RATE_LIMIT_COUNT          = 20;
	private const RATE_LIMIT_COUNT_TO_BLOCK = 40;
	
	public static function startSession(): void
	{
		session_start();

		if (!isset($_SESSION['user']))
			$_SESSION['user']['role'] = 'visitor';

		if (!isset($_SESSION['rate_limit']))
			$_SESSION['rate_limit'] = new SplDoublyLinkedList();
	}
	
	public static function endSession(): void
	{
		session_unset();
		setcookie(session_name(), session_id(), time() - 60 * 60 * 60 * 24);
		session_destroy();
	}
	
	public static function isMaintenanceModeActive(): bool
	{
		$fileName = Configuration::getMaintenanceModeFileName();
		return file_exists($fileName);
	}
	
	public static function isCurrentIpBlocked(): bool
	{
		$key = $_SERVER['REMOTE_ADDR'];
		$map = (require self::BLOCKED_IPS_FILENAME);
		
		return isset($map[$key]);
	}
	
	public static function isRequestForbidden(): bool
	{
		$blockedRequests = (require self::BLOCKED_REQUESTS_FILENAME);
		
		foreach ($blockedRequests as $blockedRequest)
		{
			if (str_contains($_SERVER['REQUEST_URI'], $blockedRequest))
				return true;
		}
		
		return false;
	}
	
	public static function isCurrentUserAgentBlocked(): bool
	{
		$blockedAgents = (require self::BLOCKED_USER_AGENTS_FILENAME);
		
		foreach ($blockedAgents as $blockedAgent)
		{
			if (str_contains($_SERVER['HTTP_USER_AGENT'], $blockedAgent))
				return true;
		}
		
		return false;
	}
	
	public static function blockCurrentIp(): void
	{
		$key = $_SERVER['REMOTE_ADDR'];
		
		$map = (require self::BLOCKED_IPS_FILENAME);
		$map[$key] = 1;
		
		$phpCode = "<?php\n\nreturn ".var_export($map, true).";\n";
		$tmpName = self::BLOCKINGS_DIRECTORY.'/.'.uniqid('', true).'.tmp';
		
		file_put_contents($tmpName, $phpCode, LOCK_EX);
		rename($tmpName, self::BLOCKED_IPS_FILENAME);
		
		opcache_invalidate(self::BLOCKED_IPS_FILENAME, true);
	}
	
	public static function updateRateLimit(): void
	{
		$now = time();
		
		while (!$_SESSION['rate_limit']->isEmpty() && $now - $_SESSION['rate_limit']->bottom() >= self::RATE_LIMIT_WINDOW)
			$_SESSION['rate_limit']->shift();
		
		if (!self::isCurrentUserAdministrator())
			$_SESSION['rate_limit']->push($now);
	}
	
	public static function isRateLimitExceeded(): bool
	{
		return $_SESSION['rate_limit']->count() > self::RATE_LIMIT_COUNT;
	}
	
	public static function isRateLimitExceededToBlock(): bool
	{
		return $_SESSION['rate_limit']->count() > self::RATE_LIMIT_COUNT_TO_BLOCK;
	}
	
	public static function isCurrentUser(int|null $id): bool
	{
		if (isset($_SESSION['user']['id']) && isset($id))
			return $_SESSION['user']['id'] === $id;
		
		return false;
	}
	
	public static function isCurrentUserVisitor(): bool
	{
		return $_SESSION['user']['role'] === 'visitor';
	}
	
	public static function isCurrentUserViolator(): bool
	{
		return $_SESSION['user']['role'] === 'violator';
	}
	
	public static function isCurrentUserContributor(): bool
	{
		return $_SESSION['user']['role'] === 'contributor';
	}
	
	public static function isCurrentUserAdministrator(): bool
	{
		return $_SESSION['user']['role'] === 'administrator';
	}
}
