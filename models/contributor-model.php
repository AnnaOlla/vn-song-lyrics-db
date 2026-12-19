<?php

class ContributorModel extends VisitorModel
{
	public function __construct(string $language, string $role = 'contributor')
	{
		parent::__construct($language, $role);
	}
	
	//------------------------------------//
	//      Methods Building Strings      //
	//------------------------------------//
	
	final protected function buildFilename(string $filename): string
	{
		return $filename.'.webp';
	}
	
	final protected function buildFullPath(string ...$values): string
	{
		return implode('/', $values);
	}
	
	//----------------------------------//
	//      Methods Handling Files      //
	//----------------------------------//
	
	private function isFileUploaded(array $file): bool
	{
		return $file['error'] === UPLOAD_ERR_OK;
	}
	
	private function isImageExtensionAllowed(array $file): bool
	{
		$allowedExtensions = ['jpg', 'jpeg' ,'png', 'webp'];
		
		$extension = pathinfo($file['name'], PATHINFO_EXTENSION);
		$extension = mb_strtolower($extension);
		
		return in_array($extension, $allowedExtensions, true);
	}
	
	private function isImageFormatAllowed(array $file): bool
	{
		$allowedFormats = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
		
		$format = exif_imagetype($file['tmp_name']);
		
		return in_array($format, $allowedFormats, true);
	}
	
	final protected function saveUploadedImage(array $file, string $fullPath): void
	{
		if (!$this->isFileUploaded($file))
			throw HttpStatus::ContentTooLarge->exception('File upload failed', get_defined_vars());
		
		if (!$this->isImageExtensionAllowed($file))
			throw HttpStatus::UnsupportedMediaType->exception('File extension not allowed', get_defined_vars());
		
		if (!$this->isImageFormatAllowed($file))
			throw HttpStatus::UnsupportedMediaType->exception('File format not allowed', get_defined_vars());
		
		if (!ImageProcession::readUploadedImage($file))
			throw HttpStatus::UnsupportedMediaType->exception('Failed to read image', get_defined_vars());
		
		if (!ImageProcession::convertImageToTrueColor($file))
			throw HttpStatus::UnsupportedMediaType->exception('Failed to convert image to TrueColor', get_defined_vars());
		
		if (!ImageProcession::scaleDownImage($file))
			throw HttpStatus::UnsupportedMediaType->exception('Failed to scale down image', get_defined_vars());
		
		if (!ImageProcession::applyBlurredBackdropToImage($file))
			throw HttpStatus::UnsupportedMediaType->exception('Failed to apply blurred backdrop to image', get_defined_vars());
		
		if (!ImageProcession::saveUploadedImage($file, $fullPath))
			throw HttpStatus::InternalServerError->exception('File move failed', get_defined_vars());
	}
	
	final protected function deleteUploadedFile(string $fullPath): void
	{
		if (!file_exists($fullPath))
			return;
		
		if (!unlink($fullPath))
			throw HttpStatus::InternalServerError->exception('File delete failed', get_defined_vars());
	}
	
	final protected function renameUploadedFile(string $oldFullPath, string $newFullPath): void
	{
		if (!file_exists($oldFullPath))
			return;
		
		if (!rename($oldFullPath, $newFullPath))
			throw HttpStatus::InternalServerError->exception('File rename failed', get_defined_vars());
	}
	
	//------------------------------------------//
	//      Methods Fetching Specific Info      //
	//------------------------------------------//
	
	final public function getSongCurrentCount(string $albumUri): int
	{
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				COUNT(*) AS result
			FROM
				songs AS s
			JOIN
				albums AS a
			ON
				a.id = s.album_id
			WHERE
				a.uri = :album_uri
			'
		);
		
		$stmt->bindParam(':album_uri', $albumUri, PDO::PARAM_STR);
		$stmt->execute();
		
		$count = $stmt->fetch(PDO::FETCH_ASSOC);
		return $count['result'];
	}
	
	final public function getLastDiscAndTrack(string $albumUri): array|false
	{
		$stmt = $this->pdo->prepare
		(
			'
			SELECT
				s.disc_number,
				s.track_number
			FROM
				songs AS s
			JOIN
				albums AS a
			ON
				a.id = s.album_id
			WHERE
				a.uri = :album_uri
			ORDER BY
				s.disc_number DESC,
				s.track_number DESC
			LIMIT 1
			'
		);
		
		$stmt->bindParam(':album_uri', $albumUri, PDO::PARAM_STR);
		$stmt->execute();
		
		$song = $stmt->fetch(PDO::FETCH_ASSOC);
		return $song;
	}
	
	//-------------------------------------------//
	//      Methods For Checking Duplicates      //
	//-------------------------------------------//
	
	final public function gameExists(string $originalName, string $transliteratedName): bool
	{
		$uri = $this->buildUri($transliteratedName);
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT EXISTS
			(
				SELECT
					1
				FROM
					games
				WHERE
					original_name = :original_name
				OR
					transliterated_name = :transliterated_name
				OR
					uri = :uri
			)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':uri',                 $uri,                PDO::PARAM_STR);
		$stmt->execute();
		
		return $stmt->fetch(PDO::FETCH_COLUMN);
	}
	
	final public function albumExists(string $originalName, string $transliteratedName): bool
	{
		$uri = $this->buildUri($transliteratedName);
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT EXISTS
			(
				SELECT
					1
				FROM
					albums
				WHERE
					original_name = :original_name
				OR
					transliterated_name = :transliterated_name
				OR
					uri = :uri
			)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':uri',                 $uri,                PDO::PARAM_STR);
		$stmt->execute();
		
		return $stmt->fetch(PDO::FETCH_COLUMN);
	}
	
	final public function artistExists(string $originalName, string $transliteratedName): bool
	{
		$uri = $this->buildUri($transliteratedName);
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT EXISTS
			(
				SELECT
					1
				FROM
					artists
				WHERE
					original_name = :original_name
				OR
					transliterated_name = :transliterated_name
				OR
					uri = :uri
			)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':uri',                 $uri,                PDO::PARAM_STR);
		$stmt->execute();
		
		return $stmt->fetch(PDO::FETCH_COLUMN);
	}
	
	final public function characterExists(string $originalName, string $transliteratedName): bool
	{
		$uri = $this->buildUri($transliteratedName);
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT EXISTS
			(
				SELECT
					1
				FROM
					characters
				WHERE
					original_name = :original_name
				OR
					transliterated_name = :transliterated_name
				OR
					uri = :uri
			)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':uri',                 $uri,                PDO::PARAM_STR);
		$stmt->execute();
		
		return $stmt->fetch(PDO::FETCH_COLUMN);
	}
	
	final public function songExists
	(
		string $albumUri,
		string $songOriginalName,
		string $songTransliteratedName
	): bool
	{
		$songUri = $this->buildUri($songTransliteratedName);
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT EXISTS
			(
				SELECT
					1
				FROM
					songs AS s
				JOIN
					albums AS a
				ON
					s.album_id = a.id
				WHERE
					a.uri = :album_uri
				AND
				(
					s.original_name = :song_original_name
				OR
					s.transliterated_name = :transliterated_name
				OR
					s.uri = :song_uri
				)
			)
			'
		);
		
		$stmt->bindParam(':album_uri',           $albumUri,                PDO::PARAM_STR);
		$stmt->bindParam(':song_original_name',  $songOriginalName,        PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $songTransliteratedName,  PDO::PARAM_STR);
		$stmt->bindParam(':song_uri',            $songUri,                 PDO::PARAM_STR);
		
		$stmt->execute();
		
		return $stmt->fetch(PDO::FETCH_COLUMN);
	}
	
	final public function translationExists
	(
		string $albumUri,
		string $songUri,
		int    $languageId,
		int    $userAddedId
	): bool
	{
		$language = $this->getLanguage($languageId);
		
		$translationUri = $this->buildUri($language['language_en_name'].'-'.$userAddedId);
		
		$stmt = $this->pdo->prepare
		(
			'
			SELECT EXISTS
			(
				SELECT
					1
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
					t.uri = :translation_uri
				AND
					s.uri = :song_uri
				AND
					a.uri = :album_uri
			)
			'
		);
		
		$stmt->bindParam(':translation_uri', $translationUri, PDO::PARAM_STR);
		$stmt->bindParam(':song_uri',        $songUri,        PDO::PARAM_STR);
		$stmt->bindParam(':album_uri',       $albumUri,       PDO::PARAM_STR);
		$stmt->execute();
		
		return $stmt->fetch(PDO::FETCH_COLUMN);
	}
	
	//-------------------------------------------//
	//      Methods Adding Info to Database      //
	//-------------------------------------------//
	
	final public function addGame
	(
		string      $originalName,
		string      $transliteratedName,
		string|null $localizedName,
		array |null $logo,
		int   |null $vndbId,
		int         $userAddedId
	): array
	{
		$isImageUploaded = $logo ? true : false;
		$uri             = $this->buildUri($transliteratedName);
		
		$this->pdo->beginTransaction();
		
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO games
			(
				original_name,
				transliterated_name,
				localized_name,
				uri,
				is_image_uploaded,
				vndb_id,
				user_added_id,
				timestamp_added,
				status
			)
			VALUES
			(
				:original_name,
				:transliterated_name,
				:localized_name,
				:uri,
				:is_image_uploaded,
				:vndb_id,
				:user_added_id,
				NOW(),
				"unchecked"
			)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':localized_name',      $localizedName,      PDO::PARAM_STR);
		$stmt->bindParam(':uri',                 $uri,                PDO::PARAM_STR);
		$stmt->bindParam(':is_image_uploaded',   $isImageUploaded,    PDO::PARAM_BOOL);
		$stmt->bindParam(':vndb_id',             $vndbId,             PDO::PARAM_INT);
		$stmt->bindParam(':user_added_id',       $userAddedId,        PDO::PARAM_INT);
		$stmt->execute();
		
		if ($isImageUploaded)
		{
			$filename = $this->buildFilename($uri);
			$fullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Games->value, $filename);
			$this->saveUploadedImage($logo, $fullPath);
		}
		
		$id = $this->pdo->lastInsertId();
		
		$this->pdo->commit();
		
		return [$id, $uri];
	}
	
	final public function addAlbum
	(
		string      $originalName,
		string      $transliteratedName,
		string|null $localizedName,
		array |null $cover,
		int   |null $vgmdbId,
		int         $songCount,
		int         $userAddedId
	): array
	{
		$isImageUploaded = $cover ? true : false;
		$uri             = $this->buildUri($transliteratedName);
		
		$this->pdo->beginTransaction();
		
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO albums
			(
				original_name,
				transliterated_name,
				localized_name,
				uri,
				is_image_uploaded,
				vgmdb_id,
				song_count,
				user_added_id,
				timestamp_added,
				status
			)
			VALUES
			(
				:original_name,
				:transliterated_name,
				:localized_name,
				:uri,
				:is_image_uploaded,
				:vgmdb_id,
				:song_count,
				:user_added_id,
				NOW(),
				"unchecked"
			)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':localized_name',      $localizedName,      PDO::PARAM_STR);
		$stmt->bindParam(':uri',                 $uri,                PDO::PARAM_STR);
		$stmt->bindParam(':is_image_uploaded',   $isImageUploaded,    PDO::PARAM_BOOL);
		$stmt->bindParam(':vgmdb_id',            $vgmdbId,            PDO::PARAM_INT);
		$stmt->bindParam(':song_count',          $songCount,          PDO::PARAM_INT);
		$stmt->bindParam(':user_added_id',       $userAddedId,        PDO::PARAM_INT);
		$stmt->execute();
		
		if ($isImageUploaded)
		{
			$filename = $this->buildFilename($uri);
			$fullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Albums->value, $filename);
			$this->saveUploadedImage($cover, $fullPath);
		}
		
		$id = $this->pdo->lastInsertId();
		
		$this->pdo->commit();
		
		return [$id, $uri];
	}
	
	final public function addArtist
	(
		string      $originalName,
		string      $transliteratedName,
		string|null $localizedName,
		array |null $photo,
		int   |null $vgmdbId,
		int   |null $aliasOfId,
		int         $userAddedId
	): array
	{
		$isImageUploaded = $photo ? true : false;
		$uri             = $this->buildUri($transliteratedName);
		
		$this->pdo->beginTransaction();
		
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO artists
			(
				original_name,
				transliterated_name,
				localized_name,
				uri,
				is_image_uploaded,
				vgmdb_id,
				alias_of_artist_id,
				user_added_id,
				timestamp_added,
				status
			)
			VALUES
			(
				:original_name,
				:transliterated_name,
				:localized_name,
				:uri,
				:is_image_uploaded,
				:vgmdb_id,
				:alias_of_artist_id,
				:user_added_id,
				NOW(),
				"unchecked"
			)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':localized_name',      $localizedName,      PDO::PARAM_STR);
		$stmt->bindParam(':uri',                 $uri,                PDO::PARAM_STR);
		$stmt->bindParam(':is_image_uploaded',   $isImageUploaded,    PDO::PARAM_BOOL);
		$stmt->bindParam(':vgmdb_id',            $vgmdbId,            PDO::PARAM_INT);
		$stmt->bindParam(':alias_of_artist_id',  $aliasOfId,          PDO::PARAM_INT);
		$stmt->bindParam(':user_added_id',       $userAddedId,        PDO::PARAM_INT);
		$stmt->execute();
		
		if ($isImageUploaded)
		{
			$filename = $this->buildFilename($uri);
			$fullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Artists->value, $filename);
			$this->saveUploadedImage($photo, $fullPath);
		}
		
		$id = $this->pdo->lastInsertId();
		
		$this->pdo->commit();
		
		return [$id, $uri];
	}
	
	final public function addCharacter
	(
		string      $originalName,
		string      $transliteratedName,
		string|null $localizedName,
		array|null  $image,
		int|null    $vndbId,
		int         $userAddedId
	): array
	{
		$isImageUploaded = $image ? true : false;
		$uri             = $this->buildUri($transliteratedName);
		
		$this->pdo->beginTransaction();
		
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO characters
			(
				original_name,
				transliterated_name,
				localized_name,
				uri,
				is_image_uploaded,
				vndb_id,
				user_added_id,
				timestamp_added,
				status
			)
			VALUES
			(
				:original_name,
				:transliterated_name,
				:localized_name,
				:uri,
				:is_image_uploaded,
				:vndb_id,
				:user_added_id,
				NOW(),
				"unchecked"
			)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':localized_name',      $localizedName,      PDO::PARAM_STR);
		$stmt->bindParam(':uri',                 $uri,                PDO::PARAM_STR);
		$stmt->bindParam(':is_image_uploaded',   $isImageUploaded,    PDO::PARAM_BOOL);
		$stmt->bindParam(':vndb_id',             $vndbId,             PDO::PARAM_INT);
		$stmt->bindParam(':user_added_id',       $userAddedId,        PDO::PARAM_INT);
		$stmt->execute();
		
		if ($isImageUploaded)
		{
			$filename = $this->buildFilename($uri);
			$fullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Characters->value, $filename);
			$this->saveUploadedImage($image, $fullPath);
		}
		
		$id = $this->pdo->lastInsertId();
		
		$this->pdo->commit();
		
		return [$id, $uri];
	}
	
	final public function addSong
	(
		string      $albumUri,
		string      $originalName,
		string      $transliteratedName,
		string|null $localizedName,
		int         $discNumber,
		int         $trackNumber,
		bool        $hasLyrics,
		int         $userAddedId
	): array
	{
		$uri  = $discNumber.'-'.$trackNumber.'-'.$this->buildUri($transliteratedName);
		
		$stmt = $this->pdo->prepare
		(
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
			(
				:original_name,
				:transliterated_name,
				:localized_name,
				:uri,
				:has_vocal,
				(SELECT id FROM albums WHERE uri = :album_uri),
				:disc_number,
				:track_number,
				:user_added_id,
				NOW(),
				"unchecked"
			)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':localized_name',      $localizedName,      PDO::PARAM_STR);
		$stmt->bindParam(':uri',                 $uri,                PDO::PARAM_STR);
		$stmt->bindParam(':has_vocal',           $hasLyrics,          PDO::PARAM_BOOL);
		$stmt->bindParam(':album_uri',           $albumUri,           PDO::PARAM_STR);
		$stmt->bindParam(':disc_number',         $discNumber,         PDO::PARAM_INT);
		$stmt->bindParam(':track_number',        $trackNumber,        PDO::PARAM_INT);
		$stmt->bindParam(':user_added_id',       $userAddedId,        PDO::PARAM_INT);
		$stmt->execute();
		
		$id = $this->pdo->lastInsertId();
		
		return [$id, $uri];
	}
	
	final public function addLyrics
	(
		string      $albumUri,
		string      $songUri,
		int|null    $originalSongId,
		string|null $lyrics,
		string|null $notes,
		int         $userAddedId
	): void
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				songs
			SET
				original_song_id   = :original_song_id,
				lyrics             = :lyrics,
				notes              = :notes,
				user_added_id      = :user_added_id,
				timestamp_added    = NOW(),
				status             = "unchecked",
				timestamp_updated  = null,
				user_updated_id    = null,
				timestamp_reviewed = null,
				user_reviewed_id   = null
			WHERE
				uri = :song_uri
			AND
				album_id =
				(
					SELECT
						id
					FROM
						albums
					WHERE
						uri = :album_uri
				)
			'
		);
		
		$stmt->bindParam(':original_song_id', $originalSongId, PDO::PARAM_INT);
		$stmt->bindParam(':lyrics',           $lyrics,         PDO::PARAM_STR);
		$stmt->bindParam(':notes',            $notes,          PDO::PARAM_STR);
		$stmt->bindParam(':user_added_id',    $userAddedId,    PDO::PARAM_INT);
		$stmt->bindParam(':album_uri',        $albumUri,       PDO::PARAM_STR);
		$stmt->bindParam(':song_uri',         $songUri,        PDO::PARAM_STR);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to add lyrics to a song', get_defined_vars());
	}
	
	final public function addTranslation
	(
		string      $albumUri,
		string      $songUri,
		string      $name,
		int         $languageId,
		string      $lyrics,
		string|null $notes,
		int         $userAddedId
	): array
	{
		$language = $this->getLanguage($languageId);
		
		$uri = $this->buildUri($language['language_en_name'].'-'.$userAddedId);
		
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO translations
			(
				song_id,
				language_id,
				uri,
				name,
				lyrics,
				notes,
				user_added_id,
				timestamp_added,
				status
			)
			VALUES
			(
				(
					SELECT
						s.id
					FROM
						songs AS s
					JOIN
						albums AS a
					ON
						s.album_id = a.id
					WHERE
						s.uri = :song_uri
					AND
						a.uri = :album_uri
				),
				:language_id,
				:uri,
				:name,
				:lyrics,
				:notes,
				:user_added_id,
				NOW(),
				"unchecked"
			)
			'
		);
		
		$stmt->bindParam(':album_uri',     $albumUri,    PDO::PARAM_STR);
		$stmt->bindParam(':song_uri',      $songUri,     PDO::PARAM_STR);
		$stmt->bindParam(':language_id',   $languageId,  PDO::PARAM_INT);
		$stmt->bindParam(':name',          $name,        PDO::PARAM_STR);
		$stmt->bindParam(':uri',           $uri,         PDO::PARAM_STR);
		$stmt->bindParam(':lyrics',        $lyrics,      PDO::PARAM_STR);
		$stmt->bindParam(':notes',         $notes,       PDO::PARAM_STR);
		$stmt->bindParam(':user_added_id', $userAddedId, PDO::PARAM_INT);
		$stmt->execute();
		
		$id = $this->pdo->lastInsertId();
		
		return [$id, $uri];
	}
	
	final public function addGameAlbumRelation
	(
		int $gameId,
		int $albumId,
		int $userAddedId
	): void
	{
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO game_album_relations
			(
				game_id,
				album_id,
				user_added_id,
				timestamp_added,
				status
			)
			VALUES
			(
				:game_id,
				:album_id,
				:user_added_id,
				NOW(),
				"unchecked"
			)
			'
		);
		
		$stmt->bindParam(':game_id',       $gameId,      PDO::PARAM_INT);
		$stmt->bindParam(':album_id',      $albumId,     PDO::PARAM_INT);
		$stmt->bindParam(':user_added_id', $userAddedId, PDO::PARAM_INT);
		$stmt->execute();
	}
	
	final public function addSongArtistCharacterRelation
	(
		int      $songId,
		int      $artistId,
		int|null $characterId,
		int      $userAddedId
	): void
	{
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO song_artist_character_relations
			(
				song_id,
				artist_id,
				character_id,
				user_added_id,
				timestamp_added,
				status
			)
			VALUES
			(
				:song_id,
				:artist_id,
				:character_id,
				:user_added_id,
				NOW(),
				"unchecked"
			)
			'
		);
		
		$stmt->bindParam(':song_id',       $songId,      PDO::PARAM_INT);
		$stmt->bindParam(':artist_id',     $artistId,    PDO::PARAM_INT);
		$stmt->bindParam(':character_id',  $characterId, PDO::PARAM_INT);
		$stmt->bindParam(':user_added_id', $userAddedId, PDO::PARAM_INT);
		$stmt->execute();
	}
	
	final public function addCharacterGameRelation
	(
		int $characterId,
		int $gameId,
		int $userAddedId
	): void
	{
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO character_game_relations
			(
				character_id,
				game_id,
				user_added_id,
				timestamp_added,
				status
			)
			VALUES
			(
				:character_id,
				:game_id,
				:user_added_id,
				NOW(),
				"unchecked"
			)
			'
		);
		
		$stmt->bindParam(':character_id',  $characterId, PDO::PARAM_INT);
		$stmt->bindParam(':game_id',       $gameId,      PDO::PARAM_INT);
		$stmt->bindParam(':user_added_id', $userAddedId, PDO::PARAM_INT);
		$stmt->execute();
	}
	
	final public function addSongLanguageRelation
	(
		int $songId,
		int $languageId,
		int $userAddedId
	): void
	{
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO song_language_relations
			(
				song_id,
				language_id,
				user_added_id,
				timestamp_added,
				status
			)
			VALUES
			(
				:song_id,
				:language_id,
				:user_added_id,
				NOW(),
				"unchecked"
			)
			'
		);
		
		$stmt->bindParam(':song_id',       $songId,      PDO::PARAM_INT);
		$stmt->bindParam(':language_id',   $languageId,  PDO::PARAM_INT);
		$stmt->bindParam(':user_added_id', $userAddedId, PDO::PARAM_INT);
		$stmt->execute();
	}
	
	final public function addSongTagRelation
	(
		int $songId,
		int $tagId,
		int $userAddedId
	): void
	{
		$stmt = $this->pdo->prepare
		(
			'
			INSERT INTO song_tag_relations
			(
				song_id,
				tag_id,
				user_added_id,
				timestamp_added,
				status
			)
			VALUES
			(
				:song_id,
				:tag_id,
				:user_added_id,
				NOW(),
				"unchecked"
			)
			'
		);
		
		$stmt->bindParam(':song_id',       $songId,      PDO::PARAM_INT);
		$stmt->bindParam(':tag_id',        $tagId,       PDO::PARAM_INT);
		$stmt->bindParam(':user_added_id', $userAddedId, PDO::PARAM_INT);
		$stmt->execute();
	}
	
	//---------------------------------------------//
	//      Methods Updating Info in Database      //
	//---------------------------------------------//
	
	final public function updateGame
	(
		string      $oldUri,
		string      $originalName,
		string      $transliteratedName,
		string|null $localizedName,
		array|null  $logo,
		int|null    $vndbId,
		int         $userUpdatedId
	): array
	{
		if ($logo)
		{
			$isImageUploaded = true;
			$setIsImageUploaded = 'is_image_uploaded   = :is_image_uploaded,';
		}
		else
		{
			$isImageUploaded = null;
			$setIsImageUploaded = '';
		}
		
		$newUri = $this->buildUri($transliteratedName);
		
		$this->pdo->beginTransaction();
		
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				games
			SET
				original_name       = :original_name,
				transliterated_name = :transliterated_name,
				localized_name      = :localized_name,
				uri                 = :new_uri,
				'.$setIsImageUploaded.'
				vndb_id             = :vndb_id,
				user_updated_id     = :user_updated_id,
				timestamp_updated   = NOW(),
				status              = "unchecked"
			WHERE
				uri = :old_uri
			AND
				LAST_INSERT_ID(id)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':localized_name',      $localizedName,      PDO::PARAM_STR);
		$stmt->bindParam(':new_uri',             $newUri,             PDO::PARAM_STR);
		
		if ($isImageUploaded)
			$stmt->bindParam(':is_image_uploaded',   $isImageUploaded,    PDO::PARAM_BOOL);
		
		$stmt->bindParam(':vndb_id',             $vndbId,             PDO::PARAM_INT);
		$stmt->bindParam(':user_updated_id',     $userUpdatedId,      PDO::PARAM_INT);
		$stmt->bindParam(':old_uri',             $oldUri,             PDO::PARAM_STR);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to update game', get_defined_vars());
		
		if ($isImageUploaded)
		{
			$oldFilename = $this->buildFilename($oldUri);
			$oldFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Games->value, $oldFilename);
			$this->deleteUploadedFile($oldFullPath);
			
			$newFilename = $this->buildFilename($newUri);
			$newFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Games->value, $newFilename);
			$this->saveUploadedImage($logo, $newFullPath);
		}
		else
		{
			$oldFilename = $this->buildFilename($oldUri);
			$oldFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Games->value, $oldFilename);
			
			$newFilename = $this->buildFilename($newUri);
			$newFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Games->value, $newFilename);
			
			$this->renameUploadedFile($oldFullPath, $newFullPath);
		}
		
		$id = $this->pdo->lastInsertId();
		
		$this->pdo->commit();
		
		return [$id, $newUri];
	}
	
	final public function updateAlbum
	(
		string      $oldUri,
		string      $originalName,
		string      $transliteratedName,
		string|null $localizedName,
		array|null  $cover,
		int|null    $vgmdbId,
		int         $songCount,
		int         $userUpdatedId
	): array
	{
		if ($cover)
		{
			$isImageUploaded = true;
			$setIsImageUploaded = 'is_image_uploaded   = :is_image_uploaded,';
		}
		else
		{
			$isImageUploaded = null;
			$setIsImageUploaded = '';
		}
		
		$newUri = $this->buildUri($transliteratedName);
		
		$this->pdo->beginTransaction();
		
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				albums
			SET
				original_name       = :original_name,
				transliterated_name = :transliterated_name,
				localized_name      = :localized_name,
				uri                 = :new_uri,
				'.$setIsImageUploaded.'
				vgmdb_id            = :vgmdb_id,
				song_count          = :song_count,
				user_updated_id     = :user_updated_id,
				timestamp_updated   = NOW(),
				status              = "unchecked"
			WHERE
				uri = :old_uri
			AND
				LAST_INSERT_ID(id)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':localized_name',      $localizedName,      PDO::PARAM_STR);
		$stmt->bindParam(':new_uri',             $newUri,             PDO::PARAM_STR);
		
		if ($isImageUploaded)
			$stmt->bindParam(':is_image_uploaded',   $isImageUploaded,    PDO::PARAM_BOOL);
		
		$stmt->bindParam(':vgmdb_id',            $vgmdbId,            PDO::PARAM_INT);
		$stmt->bindParam(':song_count',          $songCount,          PDO::PARAM_INT);
		$stmt->bindParam(':user_updated_id',     $userUpdatedId,      PDO::PARAM_INT);
		$stmt->bindParam(':old_uri',             $oldUri,             PDO::PARAM_STR);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to update album', get_defined_vars());
		
		if ($isImageUploaded)
		{
			$oldFilename = $this->buildFilename($oldUri);
			$oldFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Albums->value, $oldFilename);
			$this->deleteUploadedFile($oldFullPath);
			
			$newFilename = $this->buildFilename($newUri);
			$newFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Albums->value, $newFilename);
			$this->saveUploadedImage($cover, $newFullPath);
		}
		else
		{
			$oldFilename = $this->buildFilename($oldUri);
			$oldFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Albums->value, $oldFilename);
			
			$newFilename = $this->buildFilename($newUri);
			$newFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Albums->value, $newFilename);
			
			$this->renameUploadedFile($oldFullPath, $newFullPath);
		}
		
		$id = $this->pdo->lastInsertId();
		
		$this->pdo->commit();
		
		return [$id, $newUri];
	}
	
	final public function updateArtist
	(
		string      $oldUri,
		string      $originalName,
		string      $transliteratedName,
		string|null $localizedName,
		array|null  $photo,
		int|null    $vgmdbId,
		int|null    $aliasOfId,
		int         $userUpdatedId
	): array
	{
		if ($photo)
		{
			$isImageUploaded = true;
			$setIsImageUploaded = 'is_image_uploaded   = :is_image_uploaded,';
		}
		else
		{
			$isImageUploaded = null;
			$setIsImageUploaded = '';
		}
		
		$newUri = $this->buildUri($transliteratedName);
		
		$this->pdo->beginTransaction();
		
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				artists
			SET
				original_name       = :original_name,
				transliterated_name = :transliterated_name,
				localized_name      = :localized_name,
				uri                 = :new_uri,
				'.$setIsImageUploaded.'
				vgmdb_id            = :vgmdb_id,
				alias_of_artist_id  = :alias_of_artist_id,
				user_updated_id     = :user_updated_id,
				timestamp_updated   = NOW(),
				status              = "unchecked"
			WHERE
				uri = :old_uri
			AND
				LAST_INSERT_ID(id)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':localized_name',      $localizedName,      PDO::PARAM_STR);
		$stmt->bindParam(':new_uri',             $newUri,             PDO::PARAM_STR);
		
		if ($isImageUploaded)
			$stmt->bindParam(':is_image_uploaded',   $isImageUploaded,    PDO::PARAM_BOOL);
		
		$stmt->bindParam(':vgmdb_id',            $vgmdbId,            PDO::PARAM_INT);
		$stmt->bindParam(':alias_of_artist_id',  $aliasOfId,          PDO::PARAM_INT);
		$stmt->bindParam(':user_updated_id',     $userUpdatedId,      PDO::PARAM_INT);
		$stmt->bindParam(':old_uri',             $oldUri,             PDO::PARAM_STR);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to update artist', get_defined_vars());
		
		if ($isImageUploaded)
		{
			$oldFilename = $this->buildFilename($oldUri);
			$oldFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Artists->value, $oldFilename);
			$this->deleteUploadedFile($oldFullPath);
			
			$newFilename = $this->buildFilename($newUri);
			$newFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Artists->value, $newFilename);
			$this->saveUploadedImage($photo, $newFullPath);
		}
		else
		{
			$oldFilename = $this->buildFilename($oldUri);
			$oldFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Artists->value, $oldFilename);
			
			$newFilename = $this->buildFilename($newUri);
			$newFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Artists->value, $newFilename);
			
			$this->renameUploadedFile($oldFullPath, $newFullPath);
		}
		
		$id = $this->pdo->lastInsertId();
		
		$this->pdo->commit();
		
		return [$id, $newUri];
	}
	
	final public function updateCharacter
	(
		string      $oldUri,
		string      $originalName,
		string      $transliteratedName,
		string|null $localizedName,
		array|null  $image,
		int|null    $vndbId,
		int         $userUpdatedId
	): array
	{
		if ($image)
		{
			$isImageUploaded = true;
			$setIsImageUploaded = 'is_image_uploaded   = :is_image_uploaded,';
		}
		else
		{
			$isImageUploaded = null;
			$setIsImageUploaded = '';
		}
		
		$newUri = $this->buildUri($transliteratedName);
		
		$this->pdo->beginTransaction();
		
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				characters
			SET
				original_name       = :original_name,
				transliterated_name = :transliterated_name,
				localized_name      = :localized_name,
				uri                 = :new_uri,
				'.$setIsImageUploaded.'
				vndb_id             = :vndb_id,
				user_updated_id     = :user_updated_id,
				timestamp_updated   = NOW(),
				status              = "unchecked"
			WHERE
				uri = :old_uri
			AND
				LAST_INSERT_ID(id)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':localized_name',      $localizedName,      PDO::PARAM_STR);
		$stmt->bindParam(':new_uri',             $newUri,             PDO::PARAM_STR);
		
		if ($isImageUploaded)
			$stmt->bindParam(':is_image_uploaded',   $isImageUploaded,    PDO::PARAM_BOOL);
		
		$stmt->bindParam(':vndb_id',             $vndbId,             PDO::PARAM_INT);
		$stmt->bindParam(':user_updated_id',     $userUpdatedId,      PDO::PARAM_INT);
		$stmt->bindParam(':old_uri',             $oldUri,             PDO::PARAM_STR);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to update character', get_defined_vars());
		
		if ($isImageUploaded)
		{
			$oldFilename = $this->buildFilename($oldUri);
			$oldFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Characters->value, $oldFilename);
			$this->deleteUploadedFile($oldFullPath);
			
			$newFilename = $this->buildFilename($newUri);
			$newFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Characters->value, $newFilename);
			$this->saveUploadedImage($image, $newFullPath);
		}
		else
		{
			$oldFilename = $this->buildFilename($oldUri);
			$oldFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Characters->value, $oldFilename);
			
			$newFilename = $this->buildFilename($newUri);
			$newFullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Characters->value, $newFilename);
			
			$this->renameUploadedFile($oldFullPath, $newFullPath);
		}
		
		$id = $this->pdo->lastInsertId();
		
		$this->pdo->commit();
		
		return [$id, $newUri];
	}
	
	final public function updateSong
	(
		string      $albumUri,
		string      $oldUri,
		string      $originalName,
		string      $transliteratedName,
		string|null $localizedName,
		int         $discNumber,
		int         $trackNumber,
		bool        $hasLyrics,
		int         $userUpdatedId
	): array
	{
		$newUri = $discNumber.'-'.$trackNumber.'-'.$this->buildUri($transliteratedName);
		
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				songs
			SET
				original_name       = :original_name,
				transliterated_name = :transliterated_name,
				localized_name      = :localized_name,
				uri                 = :new_uri,
				has_vocal           = :has_vocal,
				user_updated_id     = :user_updated_id,
				timestamp_updated   = NOW(),
				status              = "unchecked"
			WHERE
				album_id = (SELECT id FROM albums WHERE uri = :album_uri)
			AND
				uri = :old_uri
			AND
				LAST_INSERT_ID(id)
			'
		);
		
		$stmt->bindParam(':original_name',       $originalName,       PDO::PARAM_STR);
		$stmt->bindParam(':transliterated_name', $transliteratedName, PDO::PARAM_STR);
		$stmt->bindParam(':localized_name',      $localizedName,      PDO::PARAM_STR);
		$stmt->bindParam(':new_uri',             $newUri,             PDO::PARAM_STR);
		$stmt->bindParam(':has_vocal',           $hasLyrics,          PDO::PARAM_BOOL);
		$stmt->bindParam(':user_updated_id',     $userUpdatedId,      PDO::PARAM_INT);
		$stmt->bindParam(':album_uri',           $albumUri,           PDO::PARAM_STR);
		$stmt->bindParam(':old_uri',             $oldUri,             PDO::PARAM_STR);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to update song', get_defined_vars());
		
		$id = $this->pdo->lastInsertId();
		
		return [$id, $newUri];
	}
	
	final public function updateLyrics
	(
		string      $albumUri,
		string      $songUri,
		int|null    $originalSongId,
		string|null $lyrics,
		string|null $notes,
		int|null    $userUpdatedId
	): array
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				songs
			SET
				original_song_id  = :original_song_id,
				lyrics            = :lyrics,
				notes             = :notes,
				user_updated_id   = :user_updated_id,
				timestamp_updated = NOW(),
				status            = "unchecked"
			WHERE
				uri = :song_uri
			AND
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
				LAST_INSERT_ID(id)
			'
		);
		
		$stmt->bindParam(':original_song_id', $originalSongId, PDO::PARAM_INT);
		$stmt->bindParam(':lyrics',           $lyrics,         PDO::PARAM_STR);
		$stmt->bindParam(':notes',            $notes,          PDO::PARAM_STR);
		$stmt->bindParam(':user_updated_id',  $userUpdatedId,  PDO::PARAM_INT);
		$stmt->bindParam(':album_uri',        $albumUri,       PDO::PARAM_STR);
		$stmt->bindParam(':song_uri',         $songUri,        PDO::PARAM_STR);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to update lyrics', get_defined_vars());
		
		$id = $this->pdo->lastInsertId();
		
		return [$id, $songUri];
	}
	
	final public function updateTranslation
	(
		string      $albumUri,
		string      $songUri,
		string      $translationUri,
		string      $name,
		string      $lyrics,
		string|null $notes,
		int         $userUpdatedId
	): array
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				translations
			SET
				name              = :name,
				lyrics            = :lyrics,
				notes             = :notes,
				user_updated_id   = :user_updated_id,
				timestamp_updated = NOW(),
				status            = "unchecked"
			WHERE
				id =
				(
					SELECT
						t.id
					FROM
						(SELECT id, song_id, uri FROM translations) AS t
					JOIN
						songs AS s
					ON
						t.song_id = s.id
					JOIN
						albums AS a
					ON
						s.album_id = a.id
					WHERE
						t.uri = :translation_uri
					AND
						s.uri = :song_uri
					AND
						a.uri = :album_uri
				)
			AND
				LAST_INSERT_ID(id)
			'
		);
		
		$stmt->bindParam(':album_uri',       $albumUri,       PDO::PARAM_STR);
		$stmt->bindParam(':song_uri',        $songUri,        PDO::PARAM_STR);
		$stmt->bindParam(':translation_uri', $translationUri, PDO::PARAM_STR);
		$stmt->bindParam(':name',            $name,           PDO::PARAM_STR);
		$stmt->bindParam(':lyrics',          $lyrics,         PDO::PARAM_STR);
		$stmt->bindParam(':notes',           $notes,          PDO::PARAM_STR);
		$stmt->bindParam(':user_updated_id', $userUpdatedId,  PDO::PARAM_INT);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to update translation', get_defined_vars());
		
		$id = $this->pdo->lastInsertId();
		
		return [$id, $translationUri];
	}
	
	//-----------------------------------------------//
	//      Methods Deleting Info from Database      //
	//-----------------------------------------------//
	
	final public function deleteGame(array $game): void
	{
		$this->pdo->beginTransaction();
		
		$stmt = $this->pdo->prepare
		(
			'
			DELETE FROM
				games
			WHERE
				id = :id
			'
		);
		$stmt->bindParam(':id', $game['id'], PDO::PARAM_INT);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to delete game', get_defined_vars());
		
		if ($game['is_image_uploaded'])
		{
			$filename = $this->buildFilename($game['uri']);
			$fullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Games->value, $filename);
			$this->deleteUploadedFile($fullPath);
		}
		
		$this->pdo->commit();
	}
	
	final public function deleteAlbum(array $album): void
	{
		$this->pdo->beginTransaction();
		
		$stmt = $this->pdo->prepare
		(
			'
			DELETE FROM
				albums
			WHERE
				id = :id
			'
		);
		$stmt->bindParam(':id', $album['id'], PDO::PARAM_INT);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to delete album', get_defined_vars());
		
		if ($album['is_image_uploaded'])
		{
			$filename = $this->buildFilename($album['uri']);
			$fullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Albums->value, $filename);
			$this->deleteUploadedFile($fullPath);
		}
		
		$this->pdo->commit();
	}
	
	final public function deleteArtist(array $artist): void
	{
		$this->pdo->beginTransaction();
		
		$stmt = $this->pdo->prepare
		(
			'
			DELETE FROM
				artists
			WHERE
				id = :id
			'
		);
		$stmt->bindParam(':id', $artist['id'], PDO::PARAM_INT);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to delete artist', get_defined_vars());
		
		if ($artist['is_image_uploaded'])
		{
			$filename = $this->buildFilename($artist['uri']);
			$fullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Artists->value, $filename);
			$this->deleteUploadedFile($fullPath);
		}
		
		$this->pdo->commit();
	}
	
	final public function deleteCharacter(array $character): void
	{
		$this->pdo->beginTransaction();
		
		$stmt = $this->pdo->prepare
		(
			'
			DELETE FROM
				characters
			WHERE
				id = :id
			'
		);
		$stmt->bindParam(':id', $character['id'], PDO::PARAM_INT);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to delete character', get_defined_vars());
		
		if ($character['is_image_uploaded'])
		{
			$filename = $this->buildFilename($character['uri']);
			$fullPath = $this->buildFullPath(AssetFolder::Base->value, AssetFolder::Characters->value, $filename);
			$this->deleteUploadedFile($fullPath);
		}
		
		$this->pdo->commit();
	}
	
	final public function deleteSong(array $song): void
	{
		$stmt = $this->pdo->prepare
		(
			'
			DELETE FROM
				songs
			WHERE
				id = :id
			'
		);
		$stmt->bindParam(':id', $song['id'], PDO::PARAM_INT);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to delete song', get_defined_vars());
	}
	
	final public function deleteLyrics(array $song): void
	{
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				songs
			SET
				original_song_id   = NULL,
				lyrics             = NULL,
				notes              = NULL,
				user_updated_id    = NULL,
				timestamp_updated  = NULL,
				user_reviewed_id   = NULL,
				timestamp_reviewed = NULL
			WHERE
				id = :id
			'
		);
		$stmt->bindParam(':id', $song['id'], PDO::PARAM_INT);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to delete lyrics', get_defined_vars());
	}
	
	final public function deleteTranslation(array $translation): void
	{
		$stmt = $this->pdo->prepare
		(
			'
			DELETE FROM
				translations
			WHERE
				id = :id
			'
		);
		$stmt->bindParam(':id', $translation['id'], PDO::PARAM_INT);
		$stmt->execute();
		
		if ($stmt->rowCount() === 0)
			throw HttpStatus::InternalServerError->exception('Failed to delete translation', get_defined_vars());
	}
	
	final public function deleteGameAlbumRelation
	(
		int|null    $gameId      = null,
		int|null    $albumId     = null,
		string|null $whereStatus = null
	): void
	{
		if ($gameId === null && $albumId === null)
			throw HttpStatus::InternalServerError->exception(__METHOD__.' called without conditions', get_defined_vars());
		
		if (!in_array($whereStatus, [null, 'unchecked', 'checked', 'hidden'], true))
			throw HttpStatus::InternalServerError->exception(__METHOD__.' called with incorrect status', get_defined_vars());
		
		$where = [];
		$binds = [];
		
		if ($whereStatus !== null)
		{
			$where[] = 'status = :status';
			$binds[] = [':status',  $whereStatus, PDO::PARAM_STR];
		}
		
		if ($gameId !== null)
		{
			$where[] = 'game_id = :game_id';
			$binds[] = [':game_id', $gameId, PDO::PARAM_INT];
		}
		
		if ($albumId !== null)
		{
			$where[] = 'album_id = :album_id';
			$binds[] = [':album_id', $albumId, PDO::PARAM_INT];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			DELETE FROM
				game_album_relations
			WHERE
				'.implode(' AND ', $where).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
	}
	
	final public function deleteSongArtistCharacterRelation
	(
		int|null    $songId      = null,
		int|null    $artistId    = null,
		int|null    $characterId = null,
		string|null $whereStatus = null
	): void
	{
		if ($songId === null && $artistId === null && $characterId === null)
			throw HttpStatus::InternalServerError->exception('Method called without conditions', get_defined_vars());
		
		if (!in_array($whereStatus, [null, 'unchecked', 'checked', 'hidden'], true))
			throw HttpStatus::InternalServerError->exception(__METHOD__.' called with incorrect status', get_defined_vars());
		
		$where = [];
		$binds = [];
		
		if ($whereStatus !== null)
		{
			$where[] = 'status = :status';
			$binds[] = [':status',  $whereStatus, PDO::PARAM_STR];
		}
		
		if ($songId !== null)
		{
			$where[] = 'song_id = :song_id';
			$binds[] = [':song_id', $songId, PDO::PARAM_INT];
		}
		
		if ($artistId !== null)
		{
			$where[] = 'artist_id = :artist_id';
			$binds[] = [':artist_id', $artistId, PDO::PARAM_INT];
		}
		
		if ($characterId !== null)
		{
			$where[] = 'character_id = :character_id';
			$binds[] = [':character_id', $characterId, PDO::PARAM_INT];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			DELETE FROM
				song_artist_character_relations
			WHERE
				'.implode(' AND ', $where).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
	}
	
	final public function deleteCharacterGameRelation
	(
		int|null    $characterId = null,
		int|null    $gameId      = null,
		string|null $whereStatus = null
	): void
	{
		if ($characterId === null && $gameId === null)
			throw HttpStatus::InternalServerError->exception('Method called without conditions', get_defined_vars());
		
		if (!in_array($whereStatus, [null, 'unchecked', 'checked', 'hidden'], true))
			throw HttpStatus::InternalServerError->exception(__METHOD__.' called with incorrect status', get_defined_vars());
		
		$where = [];
		$binds = [];
		
		if ($whereStatus !== null)
		{
			$where[] = 'status = :status';
			$binds[] = [':status',  $whereStatus, PDO::PARAM_STR];
		}
		
		if ($characterId !== null)
		{
			$where[] = 'character_id = :character_id';
			$binds[] = [':character_id', $characterId, PDO::PARAM_INT];
		}
		
		if ($gameId !== null)
		{
			$where[] = 'game_id = :game_id';
			$binds[] = [':game_id', $gameId, PDO::PARAM_INT];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			DELETE FROM
				character_game_relations
			WHERE
				'.implode(' AND ', $where).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
	}
	
	final public function deleteSongLanguageRelation
	(
		int|null    $songId      = null,
		int|null    $languageId  = null,
		string|null $whereStatus = null
	): void
	{
		if ($songId === null && $languageId === null)
			throw HttpStatus::InternalServerError->exception('Method called without conditions', get_defined_vars());
		
		if (!in_array($whereStatus, [null, 'unchecked', 'checked', 'hidden'], true))
			throw HttpStatus::InternalServerError->exception(__METHOD__.' called with incorrect status', get_defined_vars());
		
		$where = [];
		$binds = [];
		
		if ($whereStatus !== null)
		{
			$where[] = 'status = :status';
			$binds[] = [':status',  $whereStatus, PDO::PARAM_STR];
		}
		
		if ($songId !== null)
		{
			$where[] = 'song_id = :song_id';
			$binds[] = [':song_id', $songId, PDO::PARAM_INT];
		}
		
		if ($languageId !== null)
		{
			$where[] = 'language_id = :language_id';
			$binds[] = [':language_id', $languageId, PDO::PARAM_INT];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			DELETE FROM
				song_language_relations
			WHERE
				'.implode(' AND ', $where).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
	}
	
	final public function deleteSongTagRelation
	(
		int|null    $songId      = null,
		int|null    $tagId       = null,
		string|null $whereStatus = null
	): void
	{
		if ($songId === null && $tagId === null)
			throw HttpStatus::InternalServerError->exception('Method called without conditions', get_defined_vars());
		
		if (!in_array($whereStatus, [null, 'unchecked', 'checked', 'hidden'], true))
			throw HttpStatus::InternalServerError->exception(__METHOD__.' called with incorrect status', get_defined_vars());
		
		$where = [];
		$binds = [];
		
		if ($whereStatus !== null)
		{
			$where[] = 'status = :status';
			$binds[] = [':status',  $whereStatus, PDO::PARAM_STR];
		}
		
		if ($songId !== null)
		{
			$where[] = 'song_id = :song_id';
			$binds[] = [':song_id', $songId, PDO::PARAM_INT];
		}
		
		if ($tagId !== null)
		{
			$where[] = 'tag_id = :tag_id';
			$binds[] = [':tag_id', $tagId, PDO::PARAM_INT];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			DELETE FROM
				song_tag_relations
			WHERE
				'.implode(' AND ', $where).'
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
	}
	
	//-----------------------------------------------//
	//      Methods Changing Users in Database       //
	//-----------------------------------------------//
	
	final public function updateUserData
	(
		int         $id,
		string|null $newUsername = null,
		string|null $newEmail    = null,
		string|null $newPassword = null,
		string|null $newAboutMe  = null
	)
	{
		$set  = [];
		$binds = [[':id', $id, PDO::PARAM_INT]];
		
		if ($newUsername !== null)
		{
			$set[]   = 'username = :username';
			$binds[] = [':username', $newUsername, PDO::PARAM_STR];
			
			$set[]   = 'uri = :uri';
			$binds[] = [':uri', $this->buildUri($newUsername), PDO::PARAM_STR];
		}
		
		if ($newEmail !== null)
		{
			$set[]   = 'email = :email';
			$binds[] = [':email', Cryptography::encryptData(mb_strtolower($newEmail)), PDO::PARAM_STR];
		}
		
		if ($newPassword !== null)
		{
			$set[]   = 'password = :password';
			$binds[] = [':password', Cryptography::generatePasswordHash($newPassword), PDO::PARAM_STR];
		}
		
		if ($newAboutMe !== null)
		{
			$set[]   = 'about_me = :about_me';
			$binds[] = [':about_me', $newAboutMe, PDO::PARAM_STR];
		}
		
		$stmt = $this->pdo->prepare
		(
			'
			UPDATE
				users
			SET
				'.implode(", ", $set).'
			WHERE
				id = :id
			'
		);
		
		foreach ($binds as $bind)
			$stmt->bindParam($bind[0], $bind[1], $bind[2]);
		$stmt->execute();
	}
	
	final public function deleteUser(array $user): void
	{
		$stmt = $this->pdo->prepare
		(
			'
			DELETE FROM
				users
			WHERE
				id = :id
			'
		);
		
		$stmt->bindParam(':id', $user['id'], PDO::PARAM_INT);
		$stmt->execute();
	}
}
