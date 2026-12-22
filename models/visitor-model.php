<?php

class VisitorModel extends ErrorModel
{
	protected PDO    $pdo;
	protected string $language;
	
	public function __construct(string $language, string $role = 'visitor')
	{
		$this->pdo      = Configuration::getPdo($role);
		$this->language = $language;
	}
	
	//------------------------------------//
	//        Transaction Methods         //
	//------------------------------------//
	
	final public function beginTransaction(): void
	{
		$this->pdo->beginTransaction();
	}
	
	final public function commitTransaction(): void
	{
		$this->pdo->commit();
	}
	
	final public function rollBackTransaction(): void
	{
		$this->pdo->rollBack();
	}
	
	final public function isInTransaction(): bool
	{
		return $this->pdo->inTransaction();
	}
	
	//------------------------------------//
	//      Methods Building Strings      //
	//------------------------------------//
	
	final protected function buildUri(string $value): string
	{
		$uri = mb_strtolower($value);
		$uri = preg_replace('/\s+/u', '-', $uri);
		$uri = preg_replace('/[^a-z0-9\-]*/u', '', $uri);
		return $uri;
	}
	
	//------------------------------------------//
	//      Methods Fetching Specific Info      //
	//------------------------------------------//
	
	final public function getEmailWithUserId(int $id): string|null
	{
		$stmt = $this->pdo->prepare('SELECT email FROM users WHERE id = :id');
		$stmt->bindParam(':id', $id, PDO::PARAM_INT);
		$stmt->execute();
		
		$encrypted = $stmt->fetch(PDO::FETCH_COLUMN);
		$decrypted = Cryptography::decryptData($encrypted);
		
		return $decrypted;
	}
	
	final public function getUserIdWithEmail(string $email): int|null
	{
		$email = Cryptography::encryptData(mb_strtolower($email));
		
		$stmt = $this->pdo->prepare('SELECT id FROM users WHERE email = :email');
		$stmt->bindParam(':email', $email, PDO::PARAM_STR);
		$stmt->execute();
		
		$value = $stmt->fetch(PDO::FETCH_COLUMN);
		return ($value !== false ? $value : null);
	}
	
	final public function isEmailRegistered(string $email): bool
	{
		return ($this->getUserIdWithEmail($email) !== null);
	}
	
	final public function isUsernameRegistered(string $username): bool
	{
		$stmt = $this->pdo->prepare('SELECT id FROM users WHERE username = :username');
		$stmt->bindParam(':username', $username, PDO::PARAM_STR);
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function isPasswordCorrect(int $id, string $password): bool
	{
		$stmt = $this->pdo->prepare('SELECT password FROM users WHERE id = :id');
		$stmt->bindParam(':id', $id, PDO::PARAM_INT);
		$stmt->execute();
		
		$hash = $stmt->fetch(PDO::FETCH_COLUMN);
		return Cryptography::isPasswordCorrect($password, $hash);
	}
	
	final public function createUser
	(
		string $username,
		string $password,
		string $email
	): int
	{
		$emailHash    = Cryptography::encryptData(mb_strtolower($email));
		$passwordHash = Cryptography::generatePasswordHash($password);
		$uri          = $this->buildUri($username);
		
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO users
			(
				username,
				password,
				email,
				uri,
				role_id,
				timestamp_created,
				timestamp_last_log_in
			)
			VALUES
			(
				:username,
				:password,
				:email,
				:uri,
				(SELECT id FROM roles WHERE technical_name = "user"),
				NOW(),
				NOW()
			)
			'
		);
		
		$stmt->bindParam(':username', $username,     PDO::PARAM_STR);
		$stmt->bindParam(':password', $passwordHash, PDO::PARAM_STR);
		$stmt->bindParam(':email',    $emailHash,    PDO::PARAM_STR);
		$stmt->bindParam(':uri',      $uri,          PDO::PARAM_STR);
		$stmt->execute();
		
		return $this->pdo->lastInsertId();
	}
	
	final public function updateLastLogInTimestamp(int $id): void
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				users
			SET
				timestamp_last_log_in = NOW()
			WHERE
				id = :id
			'
		);
		
		$stmt->bindParam(':id', $id, PDO::PARAM_INT);
		$stmt->execute();
	}
	
	final public function addUserFingerprint(int $userId, string $ipAddress): bool
	{
		$ipAddressHash = Cryptography::encryptData($ipAddress);
		
		$stmt = $this->pdo->prepare
		(
			'
			INSERT IGNORE INTO fingerprints
			(
				user_id,
				ip_address
			)
			VALUES
			(
				:user_id,
				:ip_address
			)
			'
		);
		
		$stmt->bindParam(':user_id',    $userId,        PDO::PARAM_INT);
		$stmt->bindParam(':ip_address', $ipAddressHash, PDO::PARAM_STR);
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function getUserData
	(
		bool        $fetchMinInfo = true,
		int|null    $id           = null,
		string|null $username     = null,
		string|null $uri          = null
	): array|null
	{
		if ($id === null && $username === null && $uri === null)
			throw HttpStatus::InternalServerError->exception(__METHOD__.' was called without arguments');
		
		$select =
		[
			'u.username       AS username',
			'u.id             AS id',
			'u.email          AS email',
			'u.uri            AS uri',
			'r.id             AS role_id',
			'r.technical_name AS role_technical_name',
			'r.name_ru        AS language_name_ru',
			'r.name_en        AS language_name_en',
			'r.name_ja        AS language_name_ja'
		];
		$where  = ['TRUE'];
		$binds  = [];
		
		if (!$fetchMinInfo)
		{
			$select[] = 'u.timestamp_created AS timestamp_created';
			$select[] = 'u.about_me          AS about_me';
		}
		
		if ($id !== null)
		{
			$where[] = 'u.id = :id';
			$binds[] = [':id', $id, PDO::PARAM_INT];
		}
		
		if ($username !== null)
		{
			$where[] = 'u.username = :username';
			$binds[] = [':username', $username, PDO::PARAM_STR];
		}
		
		if ($uri !== null)
		{
			$where[] = 'u.uri = :uri';
			$binds[] = [':uri', $uri, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				'.implode(', ', $select).'
			FROM
				users AS u
			JOIN
				roles AS r
			ON
				r.id = u.role_id
			WHERE
				'.implode(' AND ', $where).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		$userData = $stmt->fetch(PDO::FETCH_ASSOC);
		return ($userData ? $userData : null);
	}
	
	final public function getRandomCaptcha(int $length, int $strength): array
	{
		return JuliamoCaptcha::generateBase64Captcha($length, $strength);
	}
	
	final public function addFeedback(int|null $senderId, string $senderIp, string $message): int
	{
		$senderIp = Cryptography::encryptData($senderIp);
		
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO feedbacks
			(
				sender_id,
				sender_ip,
				message,
				message_timestamp
			)
			VALUES
			(
				:sender_id,
				:sender_ip,
				:message,
				NOW()
			)
			'
		);
		
		$stmt->bindParam(':sender_id', $senderId, PDO::PARAM_INT);
		$stmt->bindParam(':sender_ip', $senderIp, PDO::PARAM_STR);
		$stmt->bindParam(':message',   $message,  PDO::PARAM_STR);
		$stmt->execute();
		
		return $this->pdo->lastInsertId();
	}
	
	final public function addReport
	(
		int|null $senderId,
		string   $ipAddress,
		string   $message,
		string   $entityUri,
		string   $userAgent
	): int
	{
		$ipAddress = Cryptography::encryptData($ipAddress);
		
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO reports
			(
				sender_id,
				ip_address,
				message,
				request_uri,
				user_agent,
				timestamp_sent
			)
			VALUES
			(
				:sender_id,
				:ip_address,
				:message,
				:entity_uri,
				:user_agent,
				NOW()
			)
			'
		);
		
		$stmt->bindParam(':sender_id',  $senderId,  PDO::PARAM_INT);
		$stmt->bindParam(':ip_address', $ipAddress, PDO::PARAM_STR);
		$stmt->bindParam(':message',    $message,   PDO::PARAM_STR);
		$stmt->bindParam(':entity_uri', $entityUri, PDO::PARAM_STR);
		$stmt->bindParam(':user_agent', $userAgent, PDO::PARAM_STR);
		$stmt->execute();
		
		return $this->pdo->lastInsertId();
	}
	
	final public function getGameList
	(
		bool        $fetchMinInfo = false,
		string|null $albumUri     = null,
		string|null $characterUri = null,
		string|null $userAddedUri = null,
		string|null $status       = null,
		array       $orderBy      = ['g.transliterated_name ASC', 'g.id ASC'],
		int|null    $page         = null,
		int|null    $limit        = null,
		string|null $search       = null
	): array
	{
		$select = ['g.id', 'g.original_name', 'g.transliterated_name', 'g.localized_name'];
		$from   = ['games AS g'];
		$join   = [];
		$where  = ['TRUE'];
		$binds  = [];
		$limits = '';
		
		if (!$fetchMinInfo)
		{
			$select[] = 'g.is_image_uploaded';
			$select[] = 'g.uri';
		}
		
		if ($albumUri !== null)
		{
			$select[] = 'gar.status AS game_album_relation_status';
			$join[]   =
			'
			JOIN
				game_album_relations AS gar
			ON
				g.id = gar.game_id
			JOIN
				albums AS a
			ON
				a.id = gar.album_id
			';
			$where[]  = 'a.uri = :album_uri';
			$binds[]  = [':album_uri', $albumUri, PDO::PARAM_STR];
		}
		
		if ($characterUri !== null)
		{
			$select[] = 'cgr.status AS character_game_relation_status';
			$join[]   =
			'
			JOIN
				character_game_relations AS cgr
			ON
				g.id = cgr.game_id
			JOIN
				characters AS c
			ON
				c.id = cgr.character_id
			';
			$where[]  = 'c.uri = :character_uri';
			$binds[]  = [':character_uri', $characterUri, PDO::PARAM_STR];
		}
		
		if ($userAddedUri !== null)
		{
			$join[]   =
			'
			JOIN
				users AS u
			ON
				g.user_added_id = u.id
			';
			$where[]  = 'u.uri = :user_added_uri';
			$binds[]  = [':user_added_uri', $userAddedUri, PDO::PARAM_STR];
		}
		
		if ($status !== null)
		{
			$where[]  = 'g.status = :status';
			$binds[]  = [':status', $status, PDO::PARAM_STR];
		}
		
		if ($page !== null && $limit !== null)
		{
			$offset = ($page - 1) * $limit;
			$limits = 'LIMIT :limit OFFSET :offset';
			
			$binds[]  = [':limit',  $limit,  PDO::PARAM_INT];
			$binds[]  = [':offset', $offset, PDO::PARAM_INT];
		}
		
		if ($search !== null)
		{
			$where[]  = '(REGEXP_REPLACE(g.original_name,       "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
			            ' OR'.
			            ' REGEXP_REPLACE(g.transliterated_name, "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
						' OR'.
						' REGEXP_REPLACE(g.localized_name,      "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%"))';
			
			$binds[]  = [':search', $search, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				'.implode(', ', $select).'
			FROM
				'.implode(', ', $from).'
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			ORDER BY
				'.implode(', ', $orderBy).'
			
			'.$limits.'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getAlbumList
	(
		bool        $fetchMinInfo = false,
		string|null $gameUri      = null,
		string|null $userAddedUri = null,
		string|null $status       = null,
		array       $orderBy      = ['a.transliterated_name ASC', 'a.id ASC'],
		int|null    $page         = null,
		int|null    $limit        = null,
		string|null $search       = null
	): array
	{
		$select = ['a.id', 'a.original_name', 'a.transliterated_name', 'a.localized_name'];
		$from   = ['albums AS a'];
		$join   = [];
		$where  = ['TRUE'];
		$binds  = [];
		$limits = '';
		
		if (!$fetchMinInfo)
		{
			$select[] = 'a.is_image_uploaded';
			$select[] = 'a.uri';
			$select[] = 'a.song_count';
		}
		
		if ($gameUri !== null)
		{
			$select[] = 'gar.status AS game_album_relation_status';
			$join[]   =
			'
			JOIN
				game_album_relations AS gar
			ON
				a.id = gar.album_id
			JOIN
				games AS g
			ON
				g.id = gar.game_id
			';
			$where[]  = 'g.uri = :game_uri';
			$binds[]  = [':game_uri', $gameUri, PDO::PARAM_STR];
		}
		
		if ($userAddedUri !== null)
		{
			$join[]   =
			'
			JOIN
				users AS u
			ON
				a.user_added_id = u.id
			';
			$where[]  = 'u.uri = :user_added_uri';
			$binds[]  = [':user_added_uri', $userAddedUri, PDO::PARAM_STR];
		}
		
		if ($status !== null)
		{
			$where[]  = 'a.status = :status';
			$binds[]  = [':status', $status, PDO::PARAM_STR];
		}
		
		if ($page !== null && $limit !== null)
		{
			$offset = ($page - 1) * $limit;
			$limits = 'LIMIT :limit OFFSET :offset';
			
			$binds[]  = [':limit',  $limit,  PDO::PARAM_INT];
			$binds[]  = [':offset', $offset, PDO::PARAM_INT];
		}
		
		if ($search !== null)
		{
			$where[]  = '(REGEXP_REPLACE(a.original_name,       "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
			            ' OR'.
			            ' REGEXP_REPLACE(a.transliterated_name, "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
						' OR'.
						' REGEXP_REPLACE(a.localized_name,      "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%"))';
			
			$binds[]  = [':search', $search, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				'.implode(', ', $select).'
			FROM
				'.implode(', ', $from).'
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			ORDER BY
				'.implode(', ', $orderBy).'
			
			'.$limits.'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getArtistList
	(
		bool        $fetchMinInfo = false,
		string|null $characterUri = null,
		string|null $userAddedUri = null,
		string|null $status       = null,
		int|null    $aliasesOfId  = null,
		bool|null   $mayBeAlias   = null,
		array       $orderBy      = ['a.transliterated_name ASC', 'a.id ASC'],
		int|null    $page         = null,
		int|null    $limit        = null,
		string|null $search       = null
	): array
	{
		$select   = ['a.id', 'a.original_name', 'a.transliterated_name', 'a.localized_name'];
		$distinct = '';
		$from     = ['artists AS a'];
		$join     = [];
		$where    = ['TRUE'];
		$binds    = [];
		$limits   = '';
		
		if (!$fetchMinInfo)
		{
			$select[] = 'a.is_image_uploaded';
			$select[] = 'a.uri';
			$select[] = 'a.status';
		}
		
		if ($characterUri !== null)
		{
			$distinct = 'DISTINCT';
			$select[] = 'sar.status AS song_artist_character_relation_status';
			$join[]   =
			'
			JOIN
				song_artist_character_relations AS sar
			ON
				a.id = sar.artist_id
			JOIN
				characters AS c
			ON
				c.id = sar.character_id
			';
			$where[]  = 'c.uri = :character_uri';
			$binds[]  = [':character_uri', $characterUri, PDO::PARAM_STR];
		}
		
		if ($userAddedUri !== null)
		{
			$join[]   =
			'
			JOIN
				users AS u
			ON
				a.user_added_id = u.id
			';
			$where[]  = 'u.uri = :user_added_uri';
			$binds[]  = [':user_added_uri', $userAddedUri, PDO::PARAM_STR];
		}
		
		if ($status !== null)
		{
			$where[]  = 'a.status = :status';
			$binds[]  = [':status', $status, PDO::PARAM_STR];
		}
		
		if ($aliasesOfId !== null)
		{
			$where[]  = 'a.alias_of_artist_id = :aliases_of_id';
			$binds[]  = [':aliases_of_id', $aliasesOfId, PDO::PARAM_STR];
		}
		
		if ($mayBeAlias === false)
		{
			$where[]  = 'a.alias_of_artist_id IS NULL';
		}
		
		if ($page !== null && $limit !== null)
		{
			$offset = ($page - 1) * $limit;
			$limits = 'LIMIT :limit OFFSET :offset';
			
			$binds[]  = [':limit',  $limit,  PDO::PARAM_INT];
			$binds[]  = [':offset', $offset, PDO::PARAM_INT];
		}
		
		if ($search !== null)
		{
			$where[]  = '(REGEXP_REPLACE(a.original_name,       "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
			            ' OR'.
			            ' REGEXP_REPLACE(a.transliterated_name, "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
						' OR'.
						' REGEXP_REPLACE(a.localized_name,      "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%"))';
			
			$binds[]  = [':search', $search, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT '.$distinct.'
				'.implode(', ', $select).'
			FROM
				'.implode(', ', $from).'
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			ORDER BY
				'.implode(', ', $orderBy).'
			
			'.$limits.'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getCharacterList
	(
		bool        $fetchMinInfo = false,
		string|null $gameUri      = null,
		string|null $artistUri    = null,
		string|null $userAddedUri = null,
		string|null $status       = null,
		array       $orderBy      = ['c.transliterated_name ASC', 'c.id ASC'],
		int|null    $page         = null,
		int|null    $limit        = null,
		string|null $search       = null
	): array
	{
		$select   = ['c.id', 'c.original_name', 'c.transliterated_name', 'c.localized_name'];
		$distinct = '';
		$from     = ['characters AS c'];
		$join     = [];
		$where    = ['TRUE'];
		$binds    = [];
		$limits   = '';
		
		if (!$fetchMinInfo)
		{
			$select[] = 'c.is_image_uploaded';
			$select[] = 'c.uri';
		}
		
		if ($gameUri !== null)
		{
			$select[] = 'cgr.status AS character_game_relation_status';
			$join[]   =
			'
			JOIN
				character_game_relations AS cgr
			ON
				c.id = cgr.character_id
			JOIN
				games AS g
			ON
				g.id = cgr.game_id
			';
			$where[]  = 'g.uri = :game_uri';
			$binds[]  = [':game_uri', $gameUri, PDO::PARAM_STR];
		}
		
		if ($artistUri !== null)
		{
			$distinct = 'DISTINCT';
			$select[] = 'sar.status AS song_artist_character_relation_status';
			$join[]   =
			'
			JOIN
				song_artist_character_relations AS sar
			ON
				c.id = sar.character_id
			JOIN
				artists AS a
			ON
				a.id = sar.artist_id
			';
			$where[]  = 'a.uri = :artist_uri';
			$binds[]  = [':artist_uri', $artistUri, PDO::PARAM_STR];
		}
		
		if ($userAddedUri !== null)
		{
			$join[]   =
			'
			JOIN
				users AS u
			ON
				c.user_added_id = u.id
			';
			$where[]  = 'u.uri = :user_added_uri';
			$binds[]  = [':user_added_uri', $userAddedUri, PDO::PARAM_STR];
		}
		
		if ($status !== null)
		{
			$where[]  = 'c.status = :status';
			$binds[]  = [':status', $status, PDO::PARAM_STR];
		}
		
		if ($page !== null && $limit !== null)
		{
			$offset = ($page - 1) * $limit;
			$limits = 'LIMIT :limit OFFSET :offset';
			
			$binds[]  = [':limit',  $limit,  PDO::PARAM_INT];
			$binds[]  = [':offset', $offset, PDO::PARAM_INT];
		}
		
		if ($search !== null)
		{
			$where[]  = '(REGEXP_REPLACE(c.original_name,       "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
			            ' OR'.
			            ' REGEXP_REPLACE(c.transliterated_name, "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
						' OR'.
						' REGEXP_REPLACE(c.localized_name,      "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%"))';
			
			$binds[]  = [':search', $search, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT '.$distinct.'
				'.implode(', ', $select).'
			FROM
				'.implode(', ', $from).'
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			ORDER BY
				'.implode(', ', $orderBy).'
			
			'.$limits.'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getPerformerList
	(
		bool        $fetchMinInfo = false,
		string|null $albumUri     = null,
		string|null $songUri      = null,
		array       $orderBy      = ['ch.transliterated_name ASC', 'ar.transliterated_name ASC']
	): array
	{
		$select =
		[
			'ar.id                  AS artist_id',
			'ar.original_name       AS artist_original_name',
			'ar.transliterated_name AS artist_transliterated_name',
			'ar.localized_name      AS artist_localized_name',
			
			'ch.id                  AS character_id',
			'ch.original_name       AS character_original_name',
			'ch.transliterated_name AS character_transliterated_name',
			'ch.localized_name      AS character_localized_name',
			
			'sacr.status            AS song_artist_character_relation_status'
		];
		$where  = ['TRUE'];
		$binds  = [];
		
		if (!$fetchMinInfo)
		{
			$select[] = 'ar.uri                 AS artist_uri';
			$select[] = 'ch.uri                 AS character_uri';
		}
		
		if ($albumUri !== null)
		{
			$where[] = 'al.uri = :album_uri';
			$binds[] = [':album_uri', $albumUri, PDO::PARAM_STR];
		}
		
		if ($songUri !== null)
		{
			$where[] = 'sn.uri = :song_uri';
			$binds[] = [':song_uri', $songUri, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				'.implode(', ', $select).'
			FROM
				artists AS ar
			JOIN
				song_artist_character_relations AS sacr
			ON
				ar.id = sacr.artist_id
			LEFT JOIN
				characters AS ch
			ON
				sacr.character_id = ch.id
			JOIN
				songs AS sn
			ON
				sacr.song_id = sn.id
			JOIN
				albums AS al
			ON
				al.id = sn.album_id
			WHERE
				'.implode(' AND ', $where).'
			ORDER BY
				'.implode(', ', $orderBy).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getSongList
	(
		bool        $fetchMinInfo   = false,
		string|null $albumUri       = null,
		string|null $artistUri      = null,
		string|null $characterUri   = null,
		bool|null   $hasVocal       = null,
		bool|null   $isOriginal     = null,
		int|null    $excludeId      = null,
		string|null $userAddedUri   = null,
		string|null $status         = null,
		bool|null   $lyricsAreAdded = null,
		array       $orderBy        = ['sn.transliterated_name ASC', 'sn.id ASC'],
		int|null    $page           = null,
		int|null    $limit          = null,
		string|null $search         = null
	): array
	{
		$select   = ['sn.id', 'sn.original_name', 'sn.transliterated_name', 'sn.localized_name'];
		$distinct = '';
		$from     = ['songs AS sn'];
		$join     = [];
		$where    = ['TRUE'];
		$binds    = [];
		$limits   = '';
		
		if (!$fetchMinInfo)
		{
			$select[] = 'sn.uri';
			$select[] = 'sn.has_vocal';
			$select[] = 'sn.disc_number';
			$select[] = 'sn.track_number';
			$select[] = 'sn.user_added_id';
			$select[] = 'sn.status';
			$select[] = 'al.original_name       AS album_original_name';
			$select[] = 'al.transliterated_name AS album_transliterated_name';
			$select[] = 'al.localized_name      AS album_localized_name';
			$select[] = 'al.uri                 AS album_uri';
			$select[] = 'al.is_image_uploaded';
		}
		
		if ($albumUri !== null)
		{
			$where[]  = 'al.id = sn.album_id';
			$where[]  = 'al.uri = :album_uri';
			$binds[]  = [':album_uri', $albumUri, PDO::PARAM_STR];
		}
		
		if ($artistUri !== null || $characterUri !== null)
		{
			$select[] = 'sacr.status AS song_artist_character_relation_status';
			$distinct = 'DISTINCT';
			$join[]   = 
			'
			JOIN
				song_artist_character_relations AS sacr
			ON
				sacr.song_id = sn.id
			';
		}
		
		if ($artistUri !== null)
		{
			$join[]   = 
			'
			JOIN
				artists AS ar
			ON
				ar.id = sacr.artist_id
			';
			$where[]  = 'ar.uri = :artist_uri';
			$binds[]  = [':artist_uri', $artistUri, PDO::PARAM_STR];
		}
		
		if ($characterUri !== null)
		{
			$join[]   = 
			'
			JOIN
				characters AS ch
			ON
				ch.id = sacr.character_id
			';
			$where[]  = 'ch.uri = :character_uri';
			$binds[]  = [':character_uri', $characterUri, PDO::PARAM_STR];
		}
		
		if ($hasVocal !== null)
		{
			$where[]  = 'sn.has_vocal = :has_vocal';
			$binds[]  = [':has_vocal', $hasVocal, PDO::PARAM_BOOL];
		}
		
		if ($isOriginal === true)
		{
			$where[]  = 'sn.original_song_id IS NULL';
			$where[]  = 'sn.lyrics IS NOT NULL';
		}
		
		if ($isOriginal === false)
		{
			$where[]  = 'sn.original_song_id IS NOT NULL';
		}
		
		if ($hasVocal !== null)
		{
			$where[]  = 'sn.has_vocal = :has_vocal';
			$binds[]  = [':has_vocal', $hasVocal, PDO::PARAM_BOOL];
		}
		
		if ($excludeId !== null)
		{
			$where[]  = 'sn.id <> :exclude_id';
			$binds[]  = [':exclude_id', $excludeId, PDO::PARAM_INT];
		}
		
		if ($userAddedUri !== null)
		{
			$join[]   = 
			'
			JOIN
				users as us
			ON
				sn.user_added_id = us.id
			';
			$where[]  = 'us.uri = :user_added_uri';
			$binds[]  = [':user_added_uri', $userAddedUri, PDO::PARAM_STR];
		}
		
		if ($status !== null)
		{
			$where[]  = 'sn.status = :status';
			$binds[]  = [':status', $status, PDO::PARAM_STR];
		}
		
		if ($lyricsAreAdded === true)
		{
			$where[]  = 'sn.lyrics IS NOT NULL';
		}
		
		if ($lyricsAreAdded === false)
		{
			$where[]  = 'sn.lyrics IS NULL';
		}
		
		if ($page !== null && $limit !== null)
		{
			$offset = ($page - 1) * $limit;
			$limits = 'LIMIT :limit OFFSET :offset';
			
			$binds[]  = [':limit',  $limit,  PDO::PARAM_INT];
			$binds[]  = [':offset', $offset, PDO::PARAM_INT];
		}
		
		if ($search !== null)
		{
			$where[]  = '(REGEXP_REPLACE(sn.original_name,       "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
			            ' OR'.
			            ' REGEXP_REPLACE(sn.transliterated_name, "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
						' OR'.
						' REGEXP_REPLACE(sn.localized_name,      "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%"))';
			
			$binds[]  = [':search', $search, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT '.$distinct.'
				'.implode(', ', $select).'
			FROM
				'.implode(', ', $from).'
			JOIN
				albums AS al
			ON
				sn.album_id = al.id
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			ORDER BY
				'.implode(', ', $orderBy).'
			
			'.$limits.'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getTranslationList
	(
		bool        $fetchMinInfo = false,
		string|null $albumUri     = null,
		string|null $songUri      = null,
		string|null $userAddedUri = null,
		string|null $status       = null,
		array       $orderBy      = ['tr.id'],
		int|null    $page         = null,
		int|null    $limit        = null,
		string|null $search       = null
	): array
	{
		$select = ['tr.id', 'tr.name', 'tr.language_id'];
		$from   = ['translations AS tr'];
		$join   =
		[
			'
			JOIN
				songs AS sn
			ON
				sn.id = tr.song_id
			',
			'
			JOIN
				albums AS al
			ON
				al.id = sn.album_id
			',
			'
			JOIN
				languages AS lg
			ON
				lg.id = tr.language_id
			'
		];
		$where  = ['TRUE'];
		$binds  = [];
		$limits = '';
		
		if (!$fetchMinInfo)
		{
			$select[] = 'al.transliterated_name AS album_transliterated_name';
			$select[] = 'al.uri                 AS album_uri';
			$select[] = 'al.is_image_uploaded   AS is_image_uploaded';
			$select[] = 'sn.transliterated_name AS song_transliterated_name';
			$select[] = 'sn.uri                 AS song_uri';
			$select[] = 'tr.uri';
			$select[] = 'lg.name_ru             AS language_name_ru';
			$select[] = 'lg.name_en             AS language_name_en';
			$select[] = 'lg.name_ja             AS language_name_ja';
		}
		
		if ($albumUri !== null)
		{
			$where[] = 'al.uri = :album_uri';
			$binds[] = [':album_uri', $albumUri, PDO::PARAM_STR];
		}
		
		if ($songUri !== null)
		{
			$where[] = 'sn.uri = :song_uri';
			$binds[] = [':song_uri', $songUri, PDO::PARAM_STR];
		}
		
		if ($userAddedUri !== null)
		{
			$join[]  =
			'
			JOIN
				users as us
			ON
				tr.user_added_id = us.id
			';
			$where[] = 'us.uri = :user_added_uri';
			$binds[] = [':user_added_uri', $userAddedUri, PDO::PARAM_STR];
		}
		
		if ($status !== null)
		{
			$where[]  = 'tr.status = :status';
			$binds[]  = [':status', $status, PDO::PARAM_STR];
		}
		
		if ($page !== null && $limit !== null)
		{
			$offset = ($page - 1) * $limit;
			$limits = 'LIMIT :limit OFFSET :offset';
			
			$binds[]  = [':limit',  $limit,  PDO::PARAM_INT];
			$binds[]  = [':offset', $offset, PDO::PARAM_INT];
		}
		
		if ($search !== null)
		{
			$where[]  = 'REGEXP_REPLACE(tr.name, "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")';
			$binds[]  = [':search', $search, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				'.implode(', ', $select).'
			FROM
				'.implode(', ', $from).'
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			ORDER BY
				'.implode(', ', $orderBy).'
			
			'.$limits.'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getLanguageList
	(
		bool     $fetchMinInfo = false,
		int|null $songId       = null,
		array    $orderBy      = ['lg.id ASC']
	): array
	{
		$select = ['lg.id AS language_id'];
		$from   = ['languages AS lg'];
		$join   = [];
		$where  = ['TRUE'];
		$binds  = [];
		
		if (!$fetchMinInfo)
		{
			$select[] = 'lg.own_name AS language_own_name';
			$select[] = 'lg.name_ru  AS language_name_ru';
			$select[] = 'lg.name_en  AS language_name_en';
			$select[] = 'lg.name_ja  AS language_name_ja';
		}
		
		if ($songId !== null)
		{
			$select[] = 'slr.status as song_language_relation_status';
			
			$join[] =
			'
			JOIN
				song_language_relations AS slr
			ON
				slr.language_id = lg.id
			';
			
			$where[] = 'slr.song_id = :song_id';
			$binds[] = [':song_id', $songId, PDO::PARAM_INT];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				'.implode(', ', $select).'
			FROM
				'.implode(', ', $from).'
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			ORDER BY
				'.implode(', ', $orderBy).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getSongTagList
	(
		bool     $fetchMinInfo = false,
		int|null $songId       = null,
		array    $orderBy      = ['t.id ASC']
	): array
	{
		$select = ['t.id', 't.name_ru', 't.name_en', 't.name_ja', 't.uri'];
		$from   = ['song_tags as t'];
		$join   = [];
		$where  = ['TRUE'];
		$binds  = [];
		
		if (!$fetchMinInfo)
		{
			$select[] = 't.description_ru';
			$select[] = 't.description_en';
			$select[] = 't.description_ja';
		}
		
		if ($songId !== null)
		{
			$select[] = 'str.status as song_tag_relation_status';
			
			$join[] =
			'
			JOIN
				song_tag_relations AS str
			ON
				str.tag_id = t.id
			';
			
			$where[] = 'str.song_id = :song_id';
			$binds[] = [':song_id', $songId, PDO::PARAM_INT];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				'.implode(', ', $select).'
			FROM
				'.implode(', ', $from).'
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			ORDER BY
				'.implode(', ', $orderBy).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getFeedbackList(): array
	{
		$stmt = $this->pdo->query
		(
			'
			SELECT
				fdb.id,
				usr.username            AS sender_username,
				fdb.message,
				fdb.message_timestamp,
				fdb.sender_ip,
				mdr.username            AS moderator_username,
				fdb.reply,
				fdb.reply_timestamp
			FROM
				feedbacks AS fdb
			LEFT JOIN
				users AS usr
			ON
				usr.id = fdb.sender_id
			LEFT JOIN
				users AS mdr
			ON
				mdr.id = fdb.moderator_id
			ORDER BY
				fdb.id DESC
			'
		);
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getGameCount
	(
		string|null $search       = null,
		string|null $userAddedUri = null
	): int
	{
		$join   = [];
		$where  = ['TRUE'];
		$binds  = [];
		
		if ($search !== null)
		{
			$where[]  = '(REGEXP_REPLACE(g.original_name,       "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
			            ' OR'.
			            ' REGEXP_REPLACE(g.transliterated_name, "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
						' OR'.
						' REGEXP_REPLACE(g.localized_name,      "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%"))';
			
			$binds[]  = [':search', $search, PDO::PARAM_STR];
		}
		
		if ($userAddedUri !== null)
		{
			$join[]  =
			'
			JOIN
				users as u
			ON
				g.user_added_id = u.id
			';
			$where[] = 'u.uri = :user_added_uri';
			$binds[] = [':user_added_uri', $userAddedUri, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				COUNT(*) AS result
			FROM
				games AS g
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		$gameCount = $stmt->fetch(PDO::FETCH_ASSOC)['result'];
		return $gameCount;
	}
	
	final public function getAlbumCount
	(
		string|null $search       = null,
		string|null $userAddedUri = null
	): int
	{
		$join   = [];
		$where  = ['TRUE'];
		$binds  = [];
		
		if ($search !== null)
		{
			$where[]  = '(REGEXP_REPLACE(a.original_name,       "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
			            ' OR'.
			            ' REGEXP_REPLACE(a.transliterated_name, "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
						' OR'.
						' REGEXP_REPLACE(a.localized_name,      "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%"))';
			
			$binds[]  = [':search', $search, PDO::PARAM_STR];
		}
		
		if ($userAddedUri !== null)
		{
			$join[]  =
			'
			JOIN
				users as u
			ON
				a.user_added_id = u.id
			';
			$where[] = 'u.uri = :user_added_uri';
			$binds[] = [':user_added_uri', $userAddedUri, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				COUNT(*) AS result
			FROM
				albums AS a
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		$albumCount = $stmt->fetch(PDO::FETCH_ASSOC)['result'];
		return $albumCount;
	}
	
	final public function getArtistCount
	(
		string|null $search       = null,
		string|null $userAddedUri = null
	): int
	{
		$join   = [];
		$where  = ['TRUE'];
		$binds  = [];
		
		if ($search !== null)
		{
			$where[]  = '(REGEXP_REPLACE(a.original_name,       "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
			            ' OR'.
			            ' REGEXP_REPLACE(a.transliterated_name, "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
						' OR'.
						' REGEXP_REPLACE(a.localized_name,      "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%"))';
			
			$binds[]  = [':search', $search, PDO::PARAM_STR];
		}
		
		if ($userAddedUri !== null)
		{
			$join[]  =
			'
			JOIN
				users as u
			ON
				a.user_added_id = u.id
			';
			$where[] = 'u.uri = :user_added_uri';
			$binds[] = [':user_added_uri', $userAddedUri, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				COUNT(*) AS result
			FROM
				artists AS a
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		$artistCount = $stmt->fetch(PDO::FETCH_ASSOC)['result'];
		return $artistCount;
	}
	
	final public function getCharacterCount
	(
		string|null $search       = null,
		string|null $userAddedUri = null
	): int
	{
		$join   = [];
		$where  = ['TRUE'];
		$binds  = [];
		
		if ($search !== null)
		{
			$where[]  = '(REGEXP_REPLACE(c.original_name,       "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
			            ' OR'.
			            ' REGEXP_REPLACE(c.transliterated_name, "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
						' OR'.
						' REGEXP_REPLACE(c.localized_name,      "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%"))';
			
			$binds[]  = [':search', $search, PDO::PARAM_STR];
		}
		
		if ($userAddedUri !== null)
		{
			$join[]  =
			'
			JOIN
				users as u
			ON
				c.user_added_id = u.id
			';
			$where[] = 'u.uri = :user_added_uri';
			$binds[] = [':user_added_uri', $userAddedUri, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				COUNT(*) AS result
			FROM
				characters AS c
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		$characterCount = $stmt->fetch(PDO::FETCH_ASSOC)['result'];
		return $characterCount;
	}
	
	final public function getSongCount
	(
		string|null $search       = null,
		bool|null   $hasVocal     = null,
		bool|null   $isOriginal   = null,
		string|null $userAddedUri = null
	): int
	{
		$join   = [];
		$where  = ['TRUE'];
		$binds  = [];
		
		if ($search !== null)
		{
			$where[]  = '(REGEXP_REPLACE(s.original_name,       "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
			            ' OR'.
			            ' REGEXP_REPLACE(s.transliterated_name, "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%")'.
						' OR'.
						' REGEXP_REPLACE(s.localized_name,      "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%"))';
			
			$binds[]  = [':search', $search, PDO::PARAM_STR];
		}
		
		if ($hasVocal !== null)
		{
			$where[]  = 's.has_vocal = :has_vocal';
			$binds[]  = [':has_vocal', $hasVocal, PDO::PARAM_BOOL];
		}
		
		if ($isOriginal === true)
		{
			$where[]  = 's.original_song_id IS NULL';
			$where[]  = 's.lyrics IS NOT NULL';
		}
		
		if ($isOriginal === false)
		{
			$where[]  = 's.original_song_id IS NOT NULL';
		}
		
		if ($userAddedUri !== null)
		{
			$join[]  =
			'
			JOIN
				users as u
			ON
				s.user_added_id = u.id
			';
			$where[] = 'u.uri = :user_added_uri';
			$binds[] = [':user_added_uri', $userAddedUri, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				COUNT(*) AS result
			FROM
				songs AS s
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		$songCount = $stmt->fetch(PDO::FETCH_ASSOC)['result'];
		return $songCount;
	}
	
	final public function getTranslationCount
	(
		string|null $search       = null,
		string|null $userAddedUri = null
	): int
	{
		$join   = [];
		$where  = ['TRUE'];
		$binds  = [];
		
		if ($search !== null)
		{
			$where[]  = '(REGEXP_REPLACE(t.name, "[^\\\\p{L}\\\\p{Nd}]", "") LIKE CONCAT("%", REGEXP_REPLACE(:search, "[^\\\\p{L}\\\\p{Nd}]", ""), "%"))';
			$binds[]  = [':search', $search, PDO::PARAM_STR];
		}
		
		if ($userAddedUri !== null)
		{
			$join[]  =
			'
			JOIN
				users as u
			ON
				t.user_added_id = u.id
			';
			$where[] = 'u.uri = :user_added_uri';
			$binds[] = [':user_added_uri', $userAddedUri, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				COUNT(*) AS result
			FROM
				translations AS t
			
			'.implode("\n", $join).'
			
			WHERE
				'.implode(' AND ', $where).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		$songCount = $stmt->fetch(PDO::FETCH_ASSOC)['result'];
		return $songCount;
	}
	
	final public function getGame(string $gameUri): array|bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				gm.id,
				gm.original_name,
				gm.transliterated_name,
				gm.localized_name,
				gm.uri,
				gm.is_image_uploaded,
				gm.vndb_id,
				gm.timestamp_added,
				gm.timestamp_updated,
				gm.timestamp_reviewed,
				gm.status,
				gm.user_added_id,
				gm.user_updated_id,
				gm.user_reviewed_id,
				u1.username              AS user_username_added,
				u1.uri                   AS user_uri_added,
				u2.username              AS user_username_updated,
				u2.uri                   AS user_uri_updated,
				u3.username              AS user_username_reviewed,
				u3.uri                   AS user_uri_reviewed
			FROM
				games AS gm
			LEFT JOIN
				users AS u1
			ON
				u1.id = gm.user_added_id
			LEFT JOIN
				users AS u2
			ON
				u2.id = gm.user_updated_id
			LEFT JOIN
				users AS u3
			ON
				u3.id = gm.user_reviewed_id
			WHERE
				gm.uri = :game_uri
			'
		);
		
		$stmt->bindParam(':game_uri', $gameUri, PDO::PARAM_STR);
		$stmt->execute();
		
		$game = $stmt->fetch(PDO::FETCH_ASSOC);
		return $game;
	}
	
	final public function getAlbum(string $albumUri): array|bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				al.id,
				al.original_name,
				al.transliterated_name,
				al.localized_name,
				al.uri,
				al.vgmdb_id,
				al.is_image_uploaded,
				al.song_count,
				al.status,
				al.timestamp_added,
				al.timestamp_updated,
				al.timestamp_reviewed,
				al.user_added_id,
				al.user_updated_id,
				al.user_reviewed_id,
				u1.username              AS user_username_added,
				u1.uri                   AS user_uri_added,
				u2.username              AS user_username_updated,
				u2.uri                   AS user_uri_updated,
				u3.username              AS user_username_reviewed,
				u3.uri                   AS user_uri_reviewed
			FROM
				albums AS al
			LEFT JOIN
				game_album_relations AS gar
			ON
				gar.album_id = al.id
			LEFT JOIN
				games AS gm
			ON
				gm.id = gar.game_id
			LEFT JOIN
				users AS u1
			ON
				u1.id = al.user_added_id
			LEFT JOIN
				users AS u2
			ON
				u2.id = al.user_updated_id
			LEFT JOIN
				users AS u3
			ON
				u3.id = al.user_reviewed_id
			WHERE
				al.uri = :album_uri
			'
		);
		
		$stmt->bindParam(':album_uri', $albumUri, PDO::PARAM_STR);
		$stmt->execute();
		
		$album = $stmt->fetch(PDO::FETCH_ASSOC);
		return $album;
	}
	
	final public function getArtist(string $artistUri): array|bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				ar.id,
				ar.original_name,
				ar.transliterated_name,
				ar.localized_name,
				ar.uri,
				ar.vgmdb_id,
				ar.is_image_uploaded,
				ar.alias_of_artist_id,
				ar.status,
				ar.timestamp_added,
				ar.timestamp_updated,
				ar.timestamp_reviewed,
				ar.user_added_id,
				ar.user_updated_id,
				ar.user_reviewed_id,
				u1.username              AS user_username_added,
				u1.uri                   AS user_uri_added,
				u2.username              AS user_username_updated,
				u2.uri                   AS user_uri_updated,
				u3.username              AS user_username_reviewed,
				u3.uri                   AS user_uri_reviewed,
				al.transliterated_name   AS alias_of_transliterated_name,
				al.uri                   AS alias_of_uri
			FROM
				artists AS ar
			LEFT JOIN
				users AS u1
			ON
				u1.id = ar.user_added_id
			LEFT JOIN
				users AS u2
			ON
				u2.id = ar.user_updated_id
			LEFT JOIN
				users AS u3
			ON
				u3.id = ar.user_reviewed_id
			LEFT JOIN
				artists AS al
			ON
				ar.alias_of_artist_id = al.id
			WHERE
				ar.uri = :artist_uri
			'
		);
		
		$stmt->bindParam(':artist_uri', $artistUri, PDO::PARAM_STR);
		$stmt->execute();
		
		$artist = $stmt->fetch(PDO::FETCH_ASSOC);
		return $artist;
	}
	
	final public function getCharacter(string $characterUri): array|bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				ch.id,
				ch.original_name,
				ch.transliterated_name,
				ch.localized_name,
				ch.uri,
				ch.vndb_id,
				ch.is_image_uploaded,
				ch.status,
				ch.timestamp_added,
				ch.timestamp_updated,
				ch.timestamp_reviewed,
				ch.user_added_id,
				ch.user_updated_id,
				ch.user_reviewed_id,
				u1.username              AS user_username_added,
				u1.uri                   AS user_uri_added,
				u2.username              AS user_username_updated,
				u2.uri                   AS user_uri_updated,
				u3.username              AS user_username_reviewed,
				u3.uri                   AS user_uri_reviewed
			FROM
				characters AS ch
			LEFT JOIN
				users AS u1
			ON
				u1.id = ch.user_added_id
			LEFT JOIN
				users AS u2
			ON
				u2.id = ch.user_updated_id
			LEFT JOIN
				users AS u3
			ON
				u3.id = ch.user_reviewed_id
			WHERE
				ch.uri = :character_uri
			'
		);
		
		$stmt->bindParam(':character_uri', $characterUri, PDO::PARAM_STR);
		$stmt->execute();
		
		$character = $stmt->fetch(PDO::FETCH_ASSOC);
		return $character;
	}
	
	final public function getSong
	(
		string|null $albumUri = null,
		string|null $songUri  = null,
		int   |null $songId   = null
	): array|bool
	{
		$where  = ['TRUE'];
		$binds  = [];
		
		if ($albumUri !== null)
		{
			$where[] = 'al.id = sn.album_id';
			$where[] = 'al.uri = :album_uri';
			$binds[] = [':album_uri', $albumUri, PDO::PARAM_STR];
		}
		
		if ($songUri !== null)
		{
			$where[] = 'sn.uri = :uri';
			$binds[] = [':uri', $songUri, PDO::PARAM_STR];
		}
		
		if ($songId !== null)
		{
			$where[] = 'sn.id = :id';
			$binds[] = [':id', $songId, PDO::PARAM_INT];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				sn.id,
				sn.disc_number,
				sn.track_number,
				sn.original_name,
				sn.transliterated_name,
				sn.localized_name,
				sn.uri,
				sn.has_vocal,
				sn.original_song_id,
				(1 - ISNULL(sn.lyrics))  AS has_lyrics,
				sn.lyrics,
				sn.notes,
				sn.status,
				sn.timestamp_added,
				sn.timestamp_updated,
				sn.timestamp_reviewed,
				sn.user_added_id,
				sn.user_updated_id,
				sn.user_reviewed_id,
				(
					SELECT
						GROUP_CONCAT(lg.name_ru ORDER BY lg.name_ru SEPARATOR ", ") AS language_name_ru
					FROM
						languages AS lg
					LEFT JOIN
						song_language_relations AS slr
					ON
						lg.id = slr.language_id
					WHERE
						slr.song_id = sn.id
				) AS language_name_ru,
				(
					SELECT
						GROUP_CONCAT(lg.name_en ORDER BY lg.name_en SEPARATOR ", ") AS language_name_en
					FROM
						languages AS lg
					LEFT JOIN
						song_language_relations AS slr
					ON
						lg.id = slr.language_id
					WHERE
						slr.song_id = sn.id
				) AS language_name_en,
				(
					SELECT
						GROUP_CONCAT(lg.name_ja ORDER BY lg.name_ja SEPARATOR "、") AS language_name_ja
					FROM
						languages AS lg
					LEFT JOIN
						song_language_relations AS slr
					ON
						lg.id = slr.language_id
					WHERE
						slr.song_id = sn.id
				) AS language_name_ja,
				u1.username                    AS user_username_added,
				u1.uri                         AS user_uri_added,
				u2.username                    AS user_username_updated,
				u2.uri                         AS user_uri_updated,
				u3.username                    AS user_username_reviewed,
				u3.uri                         AS user_uri_reviewed,
				al.uri                         AS album_uri,
				al.transliterated_name         AS album_transliterated_name
			FROM
				songs AS sn
			LEFT JOIN
				users AS u1
			ON
				u1.id = sn.user_added_id
			LEFT JOIN
				users AS u2
			ON
				u2.id = sn.user_updated_id
			LEFT JOIN
				users AS u3
			ON
				u3.id = sn.user_reviewed_id
			JOIN
				albums AS al
			ON
				al.id = sn.album_id
			WHERE
				'.implode(' AND ', $where).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
		
		$song = $stmt->fetch(PDO::FETCH_ASSOC);
		return $song;
	}
	
	final public function getTranslation
	(
		string $albumUri,
		string $songUri,
		string $translationUri
	): array|bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				tr.id,
				tr.song_id,
				tr.language_id,
				tr.name,
				tr.uri,
				tr.lyrics,
				tr.notes,
				tr.status,
				tr.timestamp_added,
				tr.timestamp_updated,
				tr.timestamp_reviewed,
				tr.user_added_id,
				tr.user_updated_id,
				tr.user_reviewed_id,
				u1.username            AS user_username_added,
				u1.uri                 AS user_uri_added,
				u2.username            AS user_username_updated,
				u2.uri                 AS user_uri_updated,
				u3.username            AS user_username_reviewed,
				u3.uri                 AS user_uri_reviewed,
				lg.name_ru             AS language_name_ru,
				lg.name_en             AS language_name_en,
				lg.name_ja             AS language_name_ja,
				al.uri                 AS album_uri,
				al.transliterated_name AS album_transliterated_name,
				sn.uri                 AS song_uri,
				sn.transliterated_name AS song_transliterated_name
			FROM
				translations AS tr
			JOIN
				languages AS lg
			ON
				lg.id = tr.language_id
			JOIN
				songs AS sn
			ON
				sn.id = tr.song_id
			JOIN
				albums AS al
			ON
				al.id = sn.album_id
			LEFT JOIN
				users AS u1
			ON
				u1.id = tr.user_added_id
			LEFT JOIN
				users AS u2
			ON
				u2.id = tr.user_updated_id
			LEFT JOIN
				users AS u3
			ON
				u3.id = tr.user_reviewed_id
			WHERE
				tr.uri = :translation_uri
			AND
				sn.uri = :song_uri
			AND
				al.uri = :album_uri
			'
		);
		
		$stmt->bindParam(':translation_uri', $translationUri, PDO::PARAM_STR);
		$stmt->bindParam(':song_uri',        $songUri,        PDO::PARAM_STR);
		$stmt->bindParam(':album_uri',       $albumUri,       PDO::PARAM_STR);
		$stmt->execute();
		
		$translation = $stmt->fetch(PDO::FETCH_ASSOC);
		return $translation;
	}
	
	final public function getLanguage(int $languageId): array
	{
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				id       AS language_id,
				own_name AS language_own_name,
				name_ru  AS language_name_ru,
				name_en  AS language_name_en,
				name_ja  AS language_name_ja
			FROM
				languages
			WHERE
				id = :language_id
			'
		);
		
		$stmt->bindParam(':language_id', $languageId, PDO::PARAM_INT);
		$stmt->execute();
		
		$language = $stmt->fetch(PDO::FETCH_ASSOC);
		return $language;
	}
	
	final public function getLastAddedGames(int $count): array
	{
		$stmt = $this->pdo->query
		(
			'
			SELECT
				g.transliterated_name,
				g.is_image_uploaded,
				g.uri
			FROM
				games AS g
			ORDER BY
				g.timestamp_added DESC
			LIMIT '.$count.'
			'
		);
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getLastAddedAlbums(int $count): array
	{
		$stmt = $this->pdo->query
		(
			'
			SELECT
				a.transliterated_name,
				a.is_image_uploaded,
				a.uri
			FROM
				albums AS a
			ORDER BY
				a.timestamp_added DESC
			LIMIT '.$count.'
			'
		);
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getLastAddedArtists(int $count): array
	{
		$stmt = $this->pdo->query
		(
			'
			SELECT
				a.transliterated_name,
				a.is_image_uploaded,
				a.uri
			FROM
				artists AS a
			ORDER BY
				a.timestamp_added DESC
			LIMIT '.$count.'
			'
		);
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getLastAddedCharacters(int $count): array
	{
		$stmt = $this->pdo->query
		(
			'
			SELECT
				c.transliterated_name,
				c.is_image_uploaded,
				c.uri
			FROM
				characters AS c
			ORDER BY
				c.timestamp_added DESC
			LIMIT '.$count.'
			'
		);
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getLastAddedLyrics(int $count): array
	{
		$stmt = $this->pdo->query
		(
			'
			SELECT
				s.transliterated_name,
				s.uri,
				a.transliterated_name AS album_transliterated_name,
				a.is_image_uploaded,
				a.uri                 AS album_uri
			FROM
				songs AS s
			JOIN
				albums AS a
			ON
				s.album_id = a.id
			WHERE
				s.has_vocal = TRUE
			AND
				s.lyrics IS NOT NULL
			ORDER BY
				s.timestamp_added DESC
			LIMIT '.$count.'
			'
		);
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
	
	final public function getLastAddedTranslations(int $count, bool $includeRomanizations): array
	{
		$stmt = $this->pdo->query
		(
			'
			SELECT
				t.name,
				t.uri,
				s.transliterated_name AS song_transliterated_name,
				s.uri                 AS song_uri,
				a.transliterated_name AS album_transliterated_name,
				a.is_image_uploaded,
				a.uri                 AS album_uri
			FROM
				translations AS t
			JOIN
				songs AS s
			ON
				t.song_id = s.id
			JOIN
				albums AS a
			ON
				s.album_id = a.id
			WHERE
				t.language_id <> (SELECT l.id FROM languages AS l WHERE l.own_name = "Romanization")
			ORDER BY
				t.timestamp_added DESC
			LIMIT '.$count.'
			'
		);
		
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
}
