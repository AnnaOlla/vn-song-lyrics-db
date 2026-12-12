<?php

final class Logger
{
	private const ERROR_LOG_DIRNAME   = 'logs/error-logs';
	private const ERROR_LOG_FILENAME  = '-error.log';
	
	private const ACCESS_LOG_DIRNAME  = 'logs/access-logs';
	private const ACCESS_LOG_FILENAME = '-access.log';
	
	private const SENSITIVE_PARAMETER_KEYS = ['nonce', 'email', 'password'];
	
	private static function hideSensitiveParameters(array $parameters): array
	{
		foreach ($parameters as $key => $value)
		{
			if (is_array($parameters[$key]))
			{
				$parameters[$key] = self::hideSensitiveParameters($parameters[$key]);
				continue;
			}
			
			$lowercasedKey = mb_strtolower($key);
			
			foreach (self::SENSITIVE_PARAMETER_KEYS as $sensitiveKey)
			{
				if (str_contains($lowercasedKey, $sensitiveKey))
					$parameters[$key] = '[hidden]';
			}
		}
		
		return $parameters;
	}
	
	private static function calculatePageGenerationTimeInMicroseconds(): float
	{
		return microtime(true) - $_SERVER['REQUEST_TIME_FLOAT'];
	}
	
	public static function logError(Throwable $exception): void
	{
		$currentDate = date("Y-m-d", $_SERVER['REQUEST_TIME']);
		$logFilename = self::ERROR_LOG_DIRNAME.'/.'.$currentDate.self::ERROR_LOG_FILENAME;
		
		$trace      = $exception->getTrace();
		$stackTrace = [];
		
		for ($i = 0; $i < count($trace); $i++)
		{
			$index = '#'.$i;
			$place = $trace[$i]['file'].'('.$trace[$i]['line'].')';
			
			if (isset($trace[$i]['class']))
				$function = $trace[$i]['class'].'->'.$trace[$i]['function'];
			else
				$function = $trace[$i]['function'];
			
			if (isset($trace[$i]['args']))
			{
				$args = self::hideSensitiveParameters($trace[$i]['args']);
				$args = print_r($args, true);
			}
			else
				$args = '';
			
			$stackTrace[] = $index.' '.$place.': '.$function.': '.$args;
		}
		
		$get   = self::hideSensitiveParameters($_GET);
		$post  = self::hideSensitiveParameters($_POST);
		$files = self::hideSensitiveParameters($_FILES);
		
		$variables = ($exception instanceof HttpException) ? $exception->getVariables() : [];
		$variables = self::hideSensitiveParameters($variables);
		
		$httpCode   = http_response_code();
		$httpStatus = HttpStatus::tryFrom($httpCode)?->name ?? 'UnknownCode';
		
		$log['date_time']       = date("Y-m-d H:i:s", $_SERVER['REQUEST_TIME']);
		$log['agent_ip']        = 'IP:          '     .($_SERVER['REMOTE_ADDR']     ?? '');
		$log['agent_info']      = 'User agent:  '     .($_SERVER['HTTP_USER_AGENT'] ?? '');
		$log['request']         = 'URI:         '     .($_SERVER['REQUEST_URI']     ?? '');
		$log['referrer']        = 'Referrer:    '     .($_SERVER['HTTP_REFERER']    ?? '');
		$log['method']          = 'Method:      '     .($_SERVER['REQUEST_METHOD']  ?? '');
		$log['http_code']       = 'HTTP status: '     .$httpCode.' ('.$httpStatus.')';
		$log['class']           = 'Exception:   '     .get_class($exception);
		$log['message']         = 'Message:     '     .$exception->getMessage();
		$log['get']             = '$_GET = '          .print_r($get, true);
		$log['post']            = '$_POST = '         .print_r($post, true);
		$log['files']           = '$_FILES = '        .print_r($files, true);
		$log['variables']       = '$_vars = '         .print_r($variables, true);
		$log['stack_trace']     = 'Stack trace: '     .PHP_EOL.implode(PHP_EOL, $stackTrace);
		$log['load_time']       = 'Generation time:   '.self::calculatePageGenerationTimeInMicroseconds();
		$log['memory_used']     = 'Memory usage:      '.memory_get_usage();
		$log['max_memory_used'] = 'Peak memory usage: '.memory_get_peak_usage();
		$log['separator']       = '----------------------------------------------------------';
		
		foreach ($log as $key => $line)
			error_log($line.PHP_EOL, 3, $logFilename);
		
		// Use the default logger too [just in case]
		error_log($exception);
	}
	
	public static function logAccess(): void
	{
		$currentDate = date("Y-m-d", $_SERVER['REQUEST_TIME']);
		$logFilename = self::ACCESS_LOG_DIRNAME.'/.'.$currentDate.self::ACCESS_LOG_FILENAME;
		
		$get   = self::hideSensitiveParameters($_GET);
		$post  = self::hideSensitiveParameters($_POST);
		$files = self::hideSensitiveParameters($_FILES);
		
		$httpCode   = http_response_code();
		$httpStatus = HttpStatus::tryFrom($httpCode)?->name ?? 'UnknownCode';
		
		$log['date_time']       = date("Y-m-d H:i:s", $_SERVER['REQUEST_TIME']);
		$log['agent_ip']        = 'IP:          '      .($_SERVER['REMOTE_ADDR']     ?? '');
		$log['agent_info']      = 'User agent:  '      .($_SERVER['HTTP_USER_AGENT'] ?? '');
		$log['request']         = 'URI:         '      .($_SERVER['REQUEST_URI']     ?? '');
		$log['referrer']        = 'Referrer:    '      .($_SERVER['HTTP_REFERER']    ?? '');
		$log['method']          = 'Method:      '      .($_SERVER['REQUEST_METHOD']  ?? '');
		$log['http_code']       = 'HTTP status: '      .$httpCode.' ('.$httpStatus.')';
		$log['get']             = '$_GET = '           .print_r($get, true);
		$log['post']            = '$_POST = '          .print_r($post, true);
		$log['files']           = '$_FILES = '         .print_r($files, true);
		$log['load_time']       = 'Generation time: '  .self::calculatePageGenerationTimeInMicroseconds();
		$log['memory_used']     = 'Memory usage:      '.memory_get_usage();
		$log['max_memory_used'] = 'Peak memory usage: '.memory_get_peak_usage();
		$log['separator']       = '----------------------------------------------------------';
		
		foreach ($log as $key => $line)
			error_log($line.PHP_EOL, 3, $logFilename);
	}
}
