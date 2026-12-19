<?php

class AdministratorModel extends ContributorModel
{
	private const SITEMAP_INDEX_NAME            = 'sitemap.xml';
	private const SITEMAP_STATIC_PAGES_NAME     = 'sitemap-static-pages.xml';
	private const SITEMAP_GAME_LIST_NAME        = 'sitemap-game-list.xml';
	private const SITEMAP_ALBUM_LIST_NAME       = 'sitemap-album-list.xml';
	private const SITEMAP_ARTIST_LIST_NAME      = 'sitemap-artist-list.xml';
	private const SITEMAP_CHARACTER_LIST_NAME   = 'sitemap-character-list.xml';
	private const SITEMAP_SONG_LIST_NAME        = 'sitemap-song-list.xml';
	private const SITEMAP_TRANSLATION_LIST_NAME = 'sitemap-translation-list.xml';
	
	public function __construct(string $language, string $role = 'administrator')
	{
		parent::__construct($language, $role);
	}
	
	final public function updateGameStatus(string $gameUri, string $status, int $userReviewedId): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				games
			SET
				user_reviewed_id   = :user_reviewed_id,
				timestamp_reviewed = NOW(),
				status             = :status
			WHERE
				uri = :game_uri
			'
		);
		
		$stmt->bindParam(':user_reviewed_id', $userReviewedId, PDO::PARAM_INT);
		$stmt->bindParam(':status',           $status,         PDO::PARAM_STR);
		$stmt->bindParam(':game_uri',         $gameUri,        PDO::PARAM_STR);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function updateAlbumStatus(string $albumUri, string $status, int $userReviewedId): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				albums
			SET
				user_reviewed_id   = :user_reviewed_id,
				timestamp_reviewed = NOW(),
				status             = :status
			WHERE
				uri = :album_uri
			'
		);
		
		$stmt->bindParam(':user_reviewed_id', $userReviewedId, PDO::PARAM_INT);
		$stmt->bindParam(':status',           $status,         PDO::PARAM_STR);
		$stmt->bindParam(':album_uri',        $albumUri,       PDO::PARAM_STR);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function updateArtistStatus(string $artistUri, string $status, int $userReviewedId): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				artists
			SET
				user_reviewed_id   = :user_reviewed_id,
				timestamp_reviewed = NOW(),
				status             = :status
			WHERE
				uri = :artist_uri
			'
		);
		
		$stmt->bindParam(':user_reviewed_id', $userReviewedId, PDO::PARAM_INT);
		$stmt->bindParam(':status',           $status,         PDO::PARAM_STR);
		$stmt->bindParam(':artist_uri',       $artistUri,      PDO::PARAM_STR);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function updateCharacterStatus(string $characterUri, string $status, int $userReviewedId): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				characters
			SET
				user_reviewed_id   = :user_reviewed_id,
				timestamp_reviewed = NOW(),
				status             = :status
			WHERE
				uri = :character_uri
			'
		);
		
		$stmt->bindParam(':user_reviewed_id', $userReviewedId, PDO::PARAM_INT);
		$stmt->bindParam(':status',           $status,         PDO::PARAM_STR);
		$stmt->bindParam(':character_uri',    $characterUri,   PDO::PARAM_STR);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function updateSongStatus
	(
		string $albumUri,
		string $songUri,
		string $status,
		int    $userReviewedId
	): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				songs
			SET
				user_reviewed_id   = :user_reviewed_id,
				timestamp_reviewed = NOW(),
				status             = :status
			WHERE
				album_id = (SELECT id FROM albums WHERE uri = :album_uri)
			AND
				uri = :song_uri
			'
		);
		
		$stmt->bindParam(':user_reviewed_id', $userReviewedId, PDO::PARAM_INT);
		$stmt->bindParam(':status',           $status,         PDO::PARAM_STR);
		$stmt->bindParam(':album_uri',        $albumUri,       PDO::PARAM_STR);
		$stmt->bindParam(':song_uri',         $songUri,        PDO::PARAM_STR);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function updateTranslationStatus
	(
		string $albumUri,
		string $songUri,
		string $translationUri,
		string $status,
		int    $userReviewedId
	): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				translations
			SET
				user_reviewed_id   = :user_reviewed_id,
				timestamp_reviewed = NOW(),
				status             = :status
			WHERE
				song_id =
				(
					SELECT
						id
					FROM
						songs
					WHERE
						album_id = (SELECT id FROM albums WHERE uri = :album_uri)
					AND
						uri = :song_uri
				)
			AND
				uri = :translation_uri
			'
		);
		
		$stmt->bindParam(':user_reviewed_id', $userReviewedId, PDO::PARAM_INT);
		$stmt->bindParam(':status',           $status,         PDO::PARAM_STR);
		$stmt->bindParam(':album_uri',        $albumUri,       PDO::PARAM_STR);
		$stmt->bindParam(':song_uri',         $songUri,        PDO::PARAM_STR);
		$stmt->bindParam(':translation_uri',  $translationUri, PDO::PARAM_STR);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function updateGameAlbumRelationStatus
	(
		string $gameUri,
		string $albumUri,
		string $status,
		int    $userReviewedId
	): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				game_album_relations
			SET
				user_reviewed_id   = :user_reviewed_id,
				timestamp_reviewed = NOW(),
				status             = :status
			WHERE
				game_id = (SELECT id FROM games WHERE uri = :game_uri)
			AND
				album_id = (SELECT id FROM albums WHERE uri = :album_uri)
			'
		);
		
		$stmt->bindParam(':status',           $status,         PDO::PARAM_STR);
		$stmt->bindParam(':game_uri',         $gameUri,        PDO::PARAM_STR);
		$stmt->bindParam(':album_uri',        $albumUri,       PDO::PARAM_STR);
		$stmt->bindParam(':user_reviewed_id', $userReviewedId, PDO::PARAM_INT);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function updateCharacterGameRelationStatus
	(
		string $characterUri,
		string $gameUri,
		string $status,
		int    $userReviewedId
	): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				character_game_relations
			SET
				user_reviewed_id   = :user_reviewed_id,
				timestamp_reviewed = NOW(),
				status             = :status
			WHERE
				character_id = (SELECT id FROM characters WHERE uri = :character_uri)
			AND
				game_id = (SELECT id FROM games WHERE uri = :game_uri)
			'
		);
		
		$stmt->bindParam(':status',           $status,         PDO::PARAM_STR);
		$stmt->bindParam(':character_uri',    $characterUri,   PDO::PARAM_STR);
		$stmt->bindParam(':game_uri',         $gameUri,        PDO::PARAM_STR);
		$stmt->bindParam(':user_reviewed_id', $userReviewedId, PDO::PARAM_INT);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function updateSongArtistCharacterRelationStatus
	(
		string $albumUri,
		string $songUri,
		string $status,
		int    $userReviewedId
	): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				song_artist_character_relations
			SET
				user_reviewed_id   = :user_reviewed_id,
				timestamp_reviewed = NOW(),
				status             = :status
			WHERE
				song_id =
				(
					SELECT
						id
					FROM
						songs
					WHERE
						album_id = (SELECT id FROM albums WHERE uri = :album_uri)
					AND
						uri = :song_uri
				)
			'
		);
		
		$stmt->bindParam(':status',           $status,         PDO::PARAM_STR);
		$stmt->bindParam(':album_uri',        $albumUri,       PDO::PARAM_STR);
		$stmt->bindParam(':song_uri',         $songUri,        PDO::PARAM_STR);
		$stmt->bindParam(':user_reviewed_id', $userReviewedId, PDO::PARAM_INT);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function updateNonVocalSongStatus
	(
		string $albumUri,
		string $status,
		int    $userReviewedId
	): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				songs
			SET
				status             = :status,
				user_reviewed_id   = :user_id,
				timestamp_reviewed = NOW()
			WHERE
				album_id =
				(
					SELECT
						id
					FROM
						albums
					WHERE
						uri = :album_uri
				)
			AND
				has_vocal = FALSE
			'
		);
		
		$stmt->bindParam(':status',    $status,         PDO::PARAM_STR);
		$stmt->bindParam(':album_uri', $albumUri,       PDO::PARAM_STR);
		$stmt->bindParam(':user_id',   $userReviewedId, PDO::PARAM_INT);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function updateSongLanguageRelationStatus
	(
		string $albumUri,
		string $songUri,
		string $status,
		int    $userReviewedId
	): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				song_language_relations
			SET
				user_reviewed_id   = :user_reviewed_id,
				timestamp_reviewed = NOW(),
				status             = :status
			WHERE
				song_id =
				(
					SELECT
						id
					FROM
						songs
					WHERE
						album_id = (SELECT id FROM albums WHERE uri = :album_uri)
					AND
						uri = :song_uri
				)
			'
		);
		
		$stmt->bindParam(':status',           $status,         PDO::PARAM_STR);
		$stmt->bindParam(':album_uri',        $albumUri,       PDO::PARAM_STR);
		$stmt->bindParam(':song_uri',         $songUri,        PDO::PARAM_STR);
		$stmt->bindParam(':user_reviewed_id', $userReviewedId, PDO::PARAM_INT);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function updateSongTagRelationStatus
	(
		string $albumUri,
		string $songUri,
		string $status,
		int    $userReviewedId
	): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				song_tag_relations
			SET
				user_reviewed_id   = :user_reviewed_id,
				timestamp_reviewed = NOW(),
				status             = :status
			WHERE
				song_id =
				(
					SELECT
						id
					FROM
						songs
					WHERE
						album_id = (SELECT id FROM albums WHERE uri = :album_uri)
					AND
						uri = :song_uri
				)
			'
		);
		
		$stmt->bindParam(':status',           $status,         PDO::PARAM_STR);
		$stmt->bindParam(':album_uri',        $albumUri,       PDO::PARAM_STR);
		$stmt->bindParam(':song_uri',         $songUri,        PDO::PARAM_STR);
		$stmt->bindParam(':user_reviewed_id', $userReviewedId, PDO::PARAM_INT);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function addFeedbackReply(int $feedbackId, string $replyText, int $moderatorId): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				feedbacks
			SET
				moderator_id    = :moderator_id,
				reply           = :reply_text,
				reply_timestamp = NOW()
			WHERE
				id = :feedback_id
			'
		);
		
		$stmt->bindParam(':feedback_id',  $feedbackId,  PDO::PARAM_INT);
		$stmt->bindParam(':moderator_id', $moderatorId, PDO::PARAM_INT);
		$stmt->bindParam(':reply_text',   $replyText,   PDO::PARAM_STR);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function deleteFeedback(int $feedbackId): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			DELETE FROM
				feedbacks
			WHERE
				id = :feedback_id
			'
		);
		
		$stmt->bindParam(':feedback_id',  $feedbackId,  PDO::PARAM_INT);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function getReportList(): array
	{
		$stmt = $this->pdo->query
		(
			'
			SELECT 
				r.id,
				r.sender_id,
				r.ip_address,
				u.username,
				u.uri         AS user_uri,
				r.message,
				r.request_uri,
				r.user_agent,
				r.timestamp_sent,
				r.status
			FROM
				reports AS r
			LEFT JOIN
				users AS u
			ON
				r.sender_id = u.id
			'
		);
		
		$reportList = $stmt->fetchAll(PDO::FETCH_ASSOC);
		return $reportList;
	}
	
	final public function updateReportStatus(int $id, string $status): bool
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				reports
			SET
				status = :status
			WHERE
				id = :id
			'
		);
		
		$stmt->bindParam(':id',     $id,     PDO::PARAM_INT);
		$stmt->bindParam(':status', $status, PDO::PARAM_STR);
		
		$stmt->execute();
		
		return ($stmt->rowCount() !== 0);
	}
	
	final public function addLanguage
	(
		string $ownName,
		string $ruName,
		string $enName,
		string $jaName
	): int
	{
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO languages
			(
				own_name,
				name_ru,
				name_en,
				name_ja
			)
			VALUES
			(
				:own_name,
				:name_ru,
				:name_en,
				:name_ja
			)
			'
		);
		
		$stmt->bindParam(':own_name', $ownName, PDO::PARAM_STR);
		$stmt->bindParam(':name_ru',  $ruName,  PDO::PARAM_STR);
		$stmt->bindParam(':name_en',  $enName,  PDO::PARAM_STR);
		$stmt->bindParam(':name_ja',  $jaName,  PDO::PARAM_STR);
		
		$stmt->execute();
		
		return $this->pdo->lastInsertId();
	}
	
	final public function addTag
	(
		string $nameRu,
		string $nameEn,
		string $nameJa,
		string $descriptionRu,
		string $descriptionEn,
		string $descriptionJa,
		string $tableName
	): int
	{
		$uri = $this->buildUri($nameEn);
		
		if (!in_array($tableName, ['game_tags', 'album_tags', 'artist_tags', 'character_tags', 'song_tags'], true))
			throw HttpStatus::InternalServerError->exception(__METHOD__.' was called with incorrect table');
		
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO '.$tableName.'
			(
				name_ru,
				name_en,
				name_ja,
				description_ru,
				description_en,
				description_ja,
				uri
			)
			VALUES
			(
				:name_ru,
				:name_en,
				:name_ja,
				:description_ru,
				:description_en,
				:description_ja,
				:uri
			)
			'
		);
		
		$stmt->bindParam(':name_ru',         $nameRu,        PDO::PARAM_STR);
		$stmt->bindParam(':name_en',         $nameEn,        PDO::PARAM_STR);
		$stmt->bindParam(':name_ja',         $nameJa,        PDO::PARAM_STR);
		$stmt->bindParam(':description_ru',  $descriptionRu, PDO::PARAM_STR);
		$stmt->bindParam(':description_en',  $descriptionEn, PDO::PARAM_STR);
		$stmt->bindParam(':description_ja',  $descriptionJa, PDO::PARAM_STR);
		$stmt->bindParam(':uri',             $uri,           PDO::PARAM_STR);
		
		$stmt->execute();
		
		return $this->pdo->lastInsertId();
	}
	
	final public function getUserList(): array
	{
		$stmt = $this->pdo->query
		(
			'
			SELECT 
				u.id,
				r.name_en,
				u.username,
				u.uri,
				u.email,
				u.timestamp_created,
				u.timestamp_last_log_in,
				GROUP_CONCAT(f.ip_address SEPARATOR 0xFFFFFFFFFFFFFFFF) AS "fingerprints"
			FROM
				users AS u
			LEFT JOIN
				roles AS r
			ON
				u.role_id = r.id
			LEFT JOIN
				fingerprints AS f
			ON
				u.id = f.user_id
			GROUP BY
				u.id,
				r.name_en,
				u.username,
				u.email,
				u.timestamp_created,
				u.timestamp_last_log_in
			ORDER BY
				u.id
			'
		);
		
		$userList = $stmt->fetchAll(PDO::FETCH_ASSOC);
		return $userList;
	}
	
	final public function fetchDataFromVgmdbPage(array $album): array|null
	{
		$html = file_get_contents('.vgmdb-album-local-page.html');
		
		if (!$html)
			throw Exception(__METHOD__.': failed to fetch the vgmdb page for '.$album);
		
		$dom = Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
		
		// Tracklist consists of:
		// - at least 1 localization
		// - at least 1 disc in a localization
		// - at least 1 track in a disc
		$trackList = $dom->getElementById('tracklist');
		
		if (!$trackList)
			throw Exception('Tracklist for '.$album['uri'].' was not found');
		
		$localizations = [];
		
		// The page has a lot of plain text like whitespaces
		// Plain text is also a node and must be filtered out
		foreach ($trackList->childNodes as $node)
		{
			if (mb_strtolower($node->nodeName) !== 'span')
				continue;
			
			$localizations[] = $node;
		}
		
		$discography = [];
		$localizationIndex = 0;
		
		foreach ($localizations as $localization)
		{
			$discography[$localizationIndex] = [];
			$discIndex = 0;
			$discs = $localization->getElementsByTagName('table');
			
			foreach ($discs as $disc)
			{
				$discography[$localizationIndex][$discIndex] = [];
				$trackIndex = 0;
				$trackRows = $disc->getElementsByTagName('tr');
				
				foreach ($trackRows as $trackRow)
				{
					// $trackCells[0] = track number
					// $trackCells[1] = track name
					// $trackCells[2] = track duration
					// P.S. It seems that values have whitespaces around them?
					
					$trackCells = $trackRow->getElementsByTagName('td');
					$discography[$localizationIndex][$discIndex][$trackIndex] =
						mb_trim($trackCells[1]->textContent);
					
					$trackIndex++;
				}
				
				$discIndex++;
			}
			
			$localizationIndex++;
		}
		
		if (!$discography)
			return null;
		
		// Current index order:  localization -> disc -> track
		// Required index order: disc -> track -> localization
		
		$rearrangedDiscography = [];
		
		for ($i = 0; $i < count($discography); $i++)
		{
			for ($j = 0; $j < count($discography[$i]); $j++)
			{
				for ($k = 0; $k < count($discography[$i][$j]); $k++)
					$rearrangedDiscography[$j][$k][$i] = mb_trim($discography[$i][$j][$k]);
			}
		}
		
		return $rearrangedDiscography;
	}
	
	final public function fillAlbum
	(
		string $albumUri,
		array  $discNumbers,
		array  $trackNumbers,
		array  $originalNames,
		array  $transliteratedNames,
		array  $localizedNames,
		array  $haveVocal,
		int    $userAddedId
	): void
	{
		$this->pdo->beginTransaction();
		
		// Updating the song count in the album
		
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				albums
			SET
				song_count = :song_count
			WHERE
				uri = :uri
			AND
				LAST_INSERT_ID(id)
			'
		);
		
		// all arrays have the same size, so it doesn't matter which to count
		$songCount = count($discNumbers);
		
		$stmt->bindParam(':song_count', $songCount, PDO::PARAM_INT);
		$stmt->bindParam(':uri',        $albumUri,  PDO::PARAM_STR);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception(__METHOD__.': album update failed for '.$albumUri);
		
		$albumId = $this->pdo->lastInsertId();
		
		// Adding songs into the album
		
		// A lot of INSERTs must be avoided
		// It is better to run the query once
		// But using bindParam() won't work here
		// Using placeholders '?' with execute() may be the right solution
		// But what about types of variables?
		
		$sql =
		'
			INSERT INTO songs
			(
				original_name,
				transliterated_name,
				localized_name,
				uri,
				has_vocal,
				album_id,
				disc_number,
				track_number,
				user_added_id,
				timestamp_added,
				status
			)
			VALUES
		';
		
		$values = [];
		$sqlParts = [];
		
		for ($i = 0; $i < count($discNumbers); $i++)
		{
			$sqlParts[] = 
			'
			(
				?,
				?,
				?,
				?,
				?,
				?,
				?,
				?,
				?,
				NOW(),
				"unchecked"
			)
			';
			
			$values[] = $originalNames[$i];
			$values[] = $transliteratedNames[$i];
			$values[] = $localizedNames[$i];
			$values[] = $discNumbers[$i].'-'.$trackNumbers[$i].'-'.$this->buildUri($transliteratedNames[$i]);
			$values[] = $haveVocal[$i];
			$values[] = $albumId;
			$values[] = $discNumbers[$i];
			$values[] = $trackNumbers[$i];
			$values[] = $userAddedId;
		}
		$sql .= implode(',', $sqlParts);
		
		$stmt = $this->pdo->prepare($sql);
		$stmt->execute($values);
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception(__METHOD__.': song insert failed for '.$albumUri);
		
		$this->pdo->commit();
	}
	
	/*
	
	private function writeSitemapToFile(array $data, string $filepath, bool $isSitemapIndex = false): void
	{
		if ($isSitemapIndex)
		{
			$tagOuter = 'sitemapindex';
			$tagInner = 'sitemap';
		}
		else
		{
			$tagOuter = 'urlset';
			$tagInner = 'url';
		}
		
		$sitemap = new SplFileObject($filepath, 'w');
		
		$sitemap->fwrite('<?xml version="1.0" encoding="UTF-8"?>');
		$sitemap->fwrite('<'.$tagOuter.' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">');
		
		foreach ($data as $item)
		{
			$sitemap->fwrite('<'.$tagInner.'>');
			
			foreach ($item as $key => $value)
			{
				$sitemap->fwrite('<'.$key.'>');
				$sitemap->fwrite(htmlspecialchars($value ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8'));
				$sitemap->fwrite('</'.$key.'>');
			}
			
			$sitemap->fwrite('</'.$tagInner.'>');
		}
		
		$sitemap->fwrite('</'.$tagOuter.'>');
	}
	
	final public function updateStaticPageSitemap(): void
	{
		$updateTime = date('Y-m-d');
		$language = 'en';
		
		$data =
		[
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language,
				'lastmod'  =>  $updateTime,
				'priority' => '1.0'
			],
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/log-in',
				'lastmod'  => $updateTime,
				'priority' => '0.1'
			],
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/sign-up',
				'lastmod'  => $updateTime,
				'priority' => '0.1'
			],
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/game-list',
				'lastmod'  => $updateTime,
				'priority' => '0.5'
			],
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/album-list',
				'lastmod'  => $updateTime,
				'priority' => '0.5'
			],
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/artist-list',
				'lastmod'  => $updateTime,
				'priority' => '0.5'
			],
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/character-list',
				'lastmod'  => $updateTime,
				'priority' => '0.5'
			],
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/song-list',
				'lastmod'  => $updateTime,
				'priority' => '0.5'
			],
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/translation-list',
				'lastmod'  => $updateTime,
				'priority' => '0.5'
			],
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/about',
				'lastmod'  => $updateTime,
				'priority' => '0.1'
			],
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/policy',
				'lastmod'  => $updateTime,
				'priority' => '0.1'
			],
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/rules',
				'lastmod'  => $updateTime,
				'priority' => '0.1'
			],
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/writing-guide',
				'lastmod'  => $updateTime,
				'priority' => '0.1'
			],
			[
				'loc'      => 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/lyrics-example',
				'lastmod'  => $updateTime,
				'priority' => '0.1'
			]
		];
		$path = self::SITEMAP_STATIC_PAGES_NAME;
		
		$this->writeSitemapToFile($data, $path);
	}
	
	final public function updateGameListSitemap(): void
	{
		$language = 'en';
		$baseLink = 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/game/';
		
		$query = $this->pdo->query
		(
			'
			SELECT
				CONCAT("'.$baseLink.'", g.uri)                                            as loc,
				DATE_FORMAT(COALESCE(g.timestamp_updated, g.timestamp_added), "%Y-%m-%d") as lastmod,
				"0.3"                                                                     as priority
			FROM
				games as g
			'
		);
		
		$data = $query->fetchAll(PDO::FETCH_ASSOC);
		$path = self::SITEMAP_GAME_LIST_NAME;
		
		$this->writeSitemapToFile($data, $path);
	}
	
	final public function updateAlbumListSitemap(): void
	{
		$language = 'en';
		$baseLink = 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/album/';
		
		$query = $this->pdo->query
		(
			'
			SELECT
				CONCAT("'.$baseLink.'", a.uri)                                            as loc,
				DATE_FORMAT(COALESCE(a.timestamp_updated, a.timestamp_added), "%Y-%m-%d") as lastmod,
				"0.5"                                                                     as priority
			FROM
				albums as a
			'
		);
		
		$data = $query->fetchAll(PDO::FETCH_ASSOC);
		$path = self::SITEMAP_ALBUM_LIST_NAME;
		
		$this->writeSitemapToFile($data, $path);
	}
	
	final public function updateArtistListSitemap(): void
	{
		$language = 'en';
		$baseLink = 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/artist/';
		
		$query = $this->pdo->query
		(
			'
			SELECT
				CONCAT("'.$baseLink.'", a.uri)                                            as loc,
				DATE_FORMAT(COALESCE(a.timestamp_updated, a.timestamp_added), "%Y-%m-%d") as lastmod,
				"0.3"                                                                     as priority
			FROM
				artists as a
			'
		);
		
		$data = $query->fetchAll(PDO::FETCH_ASSOC);
		$path = self::SITEMAP_ARTIST_LIST_NAME;
		
		$this->writeSitemapToFile($data, $path);
	}
	
	final public function updateCharacterListSitemap(): void
	{
		$language = 'en';
		$baseLink = 'https://'.$_SERVER['HTTP_HOST'].'/'.$language.'/artist/';
		
		$query = $this->pdo->query
		(
			'
			SELECT
				CONCAT("'.$baseLink.'", c.uri)                                            as loc,
				DATE_FORMAT(COALESCE(c.timestamp_updated, c.timestamp_added), "%Y-%m-%d") as lastmod,
				"0.3"                                                                     as priority
			FROM
				characters as c
			'
		);
		
		$data = $query->fetchAll(PDO::FETCH_ASSOC);
		$path = self::SITEMAP_CHARACTER_LIST_NAME;
		
		$this->writeSitemapToFile($data, $path);
	}
	
	final public function updateSongListSitemap(): void
	{
		$language = 'en';
		$baseLink = 'https://'.$_SERVER['HTTP_HOST'].'/'.$language;
		
		$query = $this->pdo->query
		(
			'
			SELECT
				CONCAT("'.$baseLink.'", "/album/", a.uri, "/song/", s.uri)                as loc,
				DATE_FORMAT(COALESCE(s.timestamp_updated, s.timestamp_added), "%Y-%m-%d") as lastmod,
				"0.9"                                                                     as priority
			FROM
				songs as s
			JOIN
				albums as a
			ON
				s.album_id = a.id
			WHERE
				s.lyrics IS NOT NULL
			'
		);
		
		$data = $query->fetchAll(PDO::FETCH_ASSOC);
		$path = self::SITEMAP_SONG_LIST_NAME;
		
		$this->writeSitemapToFile($data, $path);
	}
	
	final public function updateTranslationListSitemap(): void
	{
		$language = 'en';
		$baseLink = 'https://'.$_SERVER['HTTP_HOST'].'/'.$language;
		
		$query = $this->pdo->query
		(
			'
			SELECT
				CONCAT("'.$baseLink.'", "/album/", a.uri, "/song/", s.uri, "/translation/", t.uri) as loc,
				DATE_FORMAT(COALESCE(s.timestamp_updated, s.timestamp_added), "%Y-%m-%d")          as lastmod,
				"0.9"                                                                              as priority
			FROM
				translations as t
			JOIN
				songs as s
			ON
				t.song_id = s.id
			JOIN
				albums as a
			ON
				s.album_id = a.id
			'
		);
		
		$data = $query->fetchAll(PDO::FETCH_ASSOC);
		$path = self::SITEMAP_TRANSLATION_LIST_NAME;
		
		$this->writeSitemapToFile($data, $path);
	}
	
	final public function updateSitemapIndex(): void
	{
		$data =
		[
			[
				'loc'     => 'https://'.$_SERVER['HTTP_HOST'].'/'.self::SITEMAP_STATIC_PAGES_NAME,
				'lastmod' => date('Y-m-d', filemtime(self::SITEMAP_STATIC_PAGES_NAME))
			],
			[
				'loc'     => 'https://'.$_SERVER['HTTP_HOST'].'/'.self::SITEMAP_GAME_LIST_NAME,
				'lastmod' => date('Y-m-d', filemtime(self::SITEMAP_GAME_LIST_NAME))
			],
			[
				'loc'     => 'https://'.$_SERVER['HTTP_HOST'].'/'.self::SITEMAP_ALBUM_LIST_NAME,
				'lastmod' => date('Y-m-d', filemtime(self::SITEMAP_ALBUM_LIST_NAME))
			],
			[
				'loc'     => 'https://'.$_SERVER['HTTP_HOST'].'/'.self::SITEMAP_ARTIST_LIST_NAME,
				'lastmod' => date('Y-m-d', filemtime(self::SITEMAP_ARTIST_LIST_NAME))
			],
			[
				'loc'     => 'https://'.$_SERVER['HTTP_HOST'].'/'.self::SITEMAP_CHARACTER_LIST_NAME,
				'lastmod' => date('Y-m-d', filemtime(self::SITEMAP_CHARACTER_LIST_NAME))
			],
			[
				'loc'     => 'https://'.$_SERVER['HTTP_HOST'].'/'.self::SITEMAP_SONG_LIST_NAME,
				'lastmod' => date('Y-m-d', filemtime(self::SITEMAP_SONG_LIST_NAME))
			],
			[
				'loc'     => 'https://'.$_SERVER['HTTP_HOST'].'/'.self::SITEMAP_TRANSLATION_LIST_NAME,
				'lastmod' => date('Y-m-d', filemtime(self::SITEMAP_TRANSLATION_LIST_NAME))
			]
		];
		$path = self::SITEMAP_INDEX_NAME;
		
		$this->writeSitemapToFile($data, $path, true);
	}
	
	*/
	
	final public function switchMaintenanceMode(): void
	{
		$fileName = Configuration::getMaintenanceModeFileName();
		
		if (file_exists($fileName))
			$result = unlink($fileName);
		else
			$result = touch($fileName);
		
		if (!$result)
			throw HttpStatus::InternalServerError->exception();
	}
}
