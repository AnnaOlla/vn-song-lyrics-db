<?php

class ContributorController extends VisitorController
{
	public function __construct(string $language)
	{
		parent::__construct($language);
		
		$this->model = new ContributorModel($language);
		$this->view = new ContributorView($language);
	}
	
	final public function handleAddGamePage(): void
	{
		if (RoleManager::getStateToAddGame() !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleAddGamePageGet();
				break;
			
			case 'POST':
				$this->handleAddGamePagePost();
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleAddGamePageGet(): void
	{
		$albums = $this->model->getAlbums
		(
			select:  ['a.original_name', 'a.transliterated_name', 'a.localized_name', 'a.id'],
			orderBy: ['a.transliterated_name']
		);
		$characters = $this->model->getCharacters
		(
			select:  ['c.original_name', 'c.transliterated_name', 'c.localized_name', 'c.id'],
			orderBy: ['c.transliterated_name']
		);
		
		$_SESSION['add_game_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderAddGamePage($albums, $characters);
	}
	
	private function handleAddGamePagePost(): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$originalName       = $_POST['original_name']             ?? null;
		$transliteratedName = $_POST['transliterated_name']       ?? null;
		$localizedName      = $_POST['localized_name']            ?? null;
		$logo               = $_FILES['logo']                     ?? null;
		$vndbLink           = $_POST['vndb_link']                 ?? null;
		$albumIds           = $_POST['album_ids']                 ?? [];
		$characterIds       = $_POST['character_ids']             ?? [];
		$userAddedId        = $_SESSION['user']['id'];
		$userNonce          = $_POST['nonce']                     ?? null;
		$serverNonce        = $_SESSION['add_game_page']['nonce'] ?? null;
		
		$originalName       = Parsing::trimNullableString($originalName);
		$transliteratedName = Parsing::trimNullableString($transliteratedName);
		$localizedName      = Parsing::trimNullableString($localizedName);
		$logo               = Parsing::getNullableFile($logo);
		$vndbId             = Parsing::parseNullableVndbId($vndbLink, 'v');
		$albumIds           = Parsing::parseNullableIntegerArray($albumIds, 1);
		$albumIds           = Parsing::removeNullValues($albumIds);
		$characterIds       = Parsing::parseNullableIntegerArray($characterIds, 1);
		$characterIds       = Parsing::removeNullValues($characterIds);
		
		$allAlbumIds        = $this->model->getAlbums(select: ['a.id']);
		$allAlbumIds        = array_column($allAlbumIds, 'id');
		$allCharacterIds    = $this->model->getCharacters(select: ['c.id']);
		$allCharacterIds    = array_column($allCharacterIds, 'id');
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($originalName, $transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('At least one of not-null values was null/empty', get_defined_vars());
		
		if (!Validation::isPrintableAscii($transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('Transliterated name was not ASCII', get_defined_vars());
		
		if (array_diff($albumIds, $allAlbumIds))
			throw HttpStatus::UnprocessableEntity->exception('At least one of albumIds was invalid', get_defined_vars());
		
		if (array_diff($characterIds, $allCharacterIds))
			throw HttpStatus::UnprocessableEntity->exception('At least one of characterIds was invalid', get_defined_vars());
		
		if ($this->model->gameExists($originalName, $transliteratedName))
			throw HttpStatus::Conflict->exception('A duplicate was sent', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			[$gameId, $gameUri] = $this->model->addGame
			(
				$originalName, 
				$transliteratedName,
				$localizedName,
				$logo,
				$vndbId,
				$userAddedId
			);
			
			foreach ($albumIds as $albumId)
				$this->model->addGameAlbumRelation($gameId, $albumId, $userAddedId);
			
			foreach ($characterIds as $characterId)
				$this->model->addCharacterGameRelation($characterId, $gameId, $userAddedId);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$link = Http::buildPath($this->language, 'game', $gameUri);
		$this->handleRedirect($link);
		
		unset($_SESSION['add_game_page']);
	}
	
	final public function handleAddAlbumPage(): void
	{
		if (RoleManager::getStateToAddAlbum() !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleAddAlbumPageGet();
				break;
			
			case 'POST':
				$this->handleAddAlbumPagePost();
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleAddAlbumPageGet(): void
	{
		$games = $this->model->getGames
		(
			select:  ['g.original_name', 'g.transliterated_name', 'g.localized_name', 'g.id'],
			orderBy: ['g.transliterated_name']
		);
		
		$_SESSION['add_album_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderAddAlbumPage($games);
	}
	
	private function handleAddAlbumPagePost(): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$originalName       = $_POST['original_name']              ?? null;
		$transliteratedName = $_POST['transliterated_name']        ?? null;
		$localizedName      = $_POST['localized_name']             ?? null;
		$cover              = $_FILES['cover']                     ?? null;
		$vgmdbLink          = $_POST['vgmdb_link']                 ?? null;
		$songCount          = $_POST['song_count']                 ?? null;
		$gameIds            = $_POST['game_ids']                   ?? [];
		$userAddedId        = $_SESSION['user']['id'];
		$userNonce          = $_POST['nonce']                      ?? null;
		$serverNonce        = $_SESSION['add_album_page']['nonce'] ?? null;
		
		$originalName       = Parsing::trimNullableString($originalName);
		$transliteratedName = Parsing::trimNullableString($transliteratedName);
		$localizedName      = Parsing::trimNullableString($localizedName);
		$cover              = Parsing::getNullableFile($cover);
		$vgmdbId            = Parsing::parseNullableVgmdbId($vgmdbLink, 'album');
		$songCount          = Parsing::parseNullableInteger($songCount, 1);
		$gameIds            = Parsing::parseNullableIntegerArray($gameIds, 1);
		$gameIds            = Parsing::removeNullValues($gameIds);
		
		$allGameIds         = $this->model->getGames(select: ['g.id']);
		$allGameIds         = array_column($allGameIds, 'id');
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($originalName, $transliteratedName, $songCount))
			throw HttpStatus::UnprocessableEntity->exception('At least one of not-null values was null/empty', get_defined_vars());
		
		if (!Validation::isPrintableAscii($transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('Transliterated name was not ASCII', get_defined_vars());
		
		if (array_diff($gameIds, $allGameIds))
			throw HttpStatus::UnprocessableEntity->exception('At least one of gameIds was invalid', get_defined_vars());
		
		if ($this->model->albumExists($originalName, $transliteratedName))
			throw HttpStatus::Conflict->exception('A duplicate was sent', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			[$albumId, $albumUri] = $this->model->addAlbum
			(
				$originalName,
				$transliteratedName,
				$localizedName,
				$cover,
				$vgmdbId,
				$songCount,
				$userAddedId
			);
			
			foreach ($gameIds as $gameId)
				$this->model->addGameAlbumRelation($gameId, $albumId, $userAddedId);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$link = Http::buildPath($this->language, 'album', $albumUri);
		$this->handleRedirect($link);
		
		unset($_SESSION['add_album_page']);
	}
	
	final public function handleAddArtistPage(): void
	{
		if (RoleManager::getStateToAddArtist() !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleAddArtistPageGet();
				break;
			
			case 'POST':
				$this->handleAddArtistPagePost();
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleAddArtistPageGet(): void
	{
		$originalArtists = $this->model->getArtists
		(
			select:     ['a.original_name', 'a.transliterated_name', 'a.localized_name', 'a.id'],
			mayBeAlias: false,
			orderBy:    ['a.transliterated_name']
		);
		
		$_SESSION['add_artist_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderAddArtistPage($originalArtists);
	}
	
	private function handleAddArtistPagePost(): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$originalName       = $_POST['original_name']               ?? null;
		$transliteratedName = $_POST['transliterated_name']         ?? null;
		$localizedName      = $_POST['localized_name']              ?? null;
		$photo              = $_FILES['photo']                      ?? null;
		$vgmdbLink          = $_POST['vgmdb_link']                  ?? null;
		$aliasOfId          = $_POST['original_artist_id']          ?? null;
		$userAddedId        = $_SESSION['user']['id'];
		$userNonce          = $_POST['nonce']                       ?? null;
		$serverNonce        = $_SESSION['add_artist_page']['nonce'] ?? null;
		
		$originalName       = Parsing::trimNullableString($originalName);
		$transliteratedName = Parsing::trimNullableString($transliteratedName);
		$localizedName      = Parsing::trimNullableString($localizedName);
		$photo              = Parsing::getNullableFile($photo);
		$vgmdbId            = Parsing::parseNullableVgmdbId($vgmdbLink, 'artist');
		$aliasOfId          = Parsing::parseNullableInteger($aliasOfId, 1);
		
		$originalArtists    = $this->model->getArtists(select: ['a.id'], mayBeAlias: false);
		$originalArtists    = array_column($originalArtists, 'id');
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($originalName, $transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('At least one of not-null values was null/empty', get_defined_vars());
		
		if (!Validation::isPrintableAscii($transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('Transliterated name was not ASCII', get_defined_vars());
		
		if ($aliasOfId && !in_array($aliasOfId, $originalArtists))
			throw HttpStatus::UnprocessableEntity->exception('aliasOfId was invalid', get_defined_vars());
		
		if ($this->model->artistExists($originalName, $transliteratedName))
			throw HttpStatus::Conflict->exception('A duplicate was sent', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
		
			[$artistId, $artistUri] = $this->model->addArtist
			(
				$originalName,
				$transliteratedName,
				$localizedName,
				$photo,
				$vgmdbId,
				$aliasOfId,
				$userAddedId
			);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$link = Http::buildPath($this->language, 'artist', $artistUri);
		$this->handleRedirect($link);
		
		unset($_SESSION['add_artist_page']);
	}
	
	final public function handleAddCharacterPage(): void
	{
		if (RoleManager::getStateToAddCharacter() !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleAddCharacterPageGet();
				break;
			
			case 'POST':
				$this->handleAddCharacterPagePost();
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleAddCharacterPageGet(): void
	{
		$games = $this->model->getGames
		(
			select:  ['g.original_name', 'g.transliterated_name', 'g.localized_name', 'g.id'],
			orderBy: ['g.transliterated_name']
		);
		
		$_SESSION['add_character_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderAddCharacterPage($games);
	}
	
	private function handleAddCharacterPagePost(): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$originalName       = $_POST['original_name']                  ?? null;
		$transliteratedName = $_POST['transliterated_name']            ?? null;
		$localizedName      = $_POST['localized_name']                 ?? null;
		$image              = $_FILES['image']                         ?? null;
		$vndbLink           = $_POST['vndb_link']                      ?? null;
		$gameIds            = $_POST['game_ids']                       ?? [];
		$userAddedId        = $_SESSION['user']['id'];
		$userNonce          = $_POST['nonce']                          ?? null;
		$serverNonce        = $_SESSION['add_character_page']['nonce'] ?? null;
		
		$originalName       = Parsing::trimNullableString($originalName);
		$transliteratedName = Parsing::trimNullableString($transliteratedName);
		$localizedName      = Parsing::trimNullableString($localizedName);
		$image              = Parsing::getNullableFile($image);
		$vndbId             = Parsing::parseNullableVndbId($vndbLink, 'c');
		$gameIds            = Parsing::parseNullableIntegerArray($gameIds, 1);
		$gameIds            = Parsing::removeNullValues($gameIds);
		
		$allGameIds         = $this->model->getGames(select: ['g.id']);
		$allGameIds         = array_column($allGameIds, 'id');
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($originalName, $transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('At least one of not-null values was null/empty', get_defined_vars());
		
		if (!Validation::isPrintableAscii($transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('Transliterated name was not ASCII', get_defined_vars());
		
		if (array_diff($gameIds, $allGameIds))
			throw HttpStatus::UnprocessableEntity->exception('At least one of gameIds was invalid', get_defined_vars());
		
		if ($this->model->characterExists($originalName, $transliteratedName))
			throw HttpStatus::Conflict->exception('A duplicate was sent', get_defined_vars());

		try
		{
			$this->model->beginTransaction();
			
			[$characterId, $characterUri] = $this->model->addCharacter
			(
				$originalName,
				$transliteratedName,
				$localizedName,
				$image,
				$vndbId,
				$userAddedId
			);
		
			foreach ($gameIds as $gameId)
				$this->model->addCharacterGameRelation($characterId, $gameId, $userAddedId);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$link = Http::buildPath($this->language, 'character', $characterUri);
		$this->handleRedirect($link);
		
		unset($_SESSION['add_character_page']);
	}
	
	final public function handleAddSongPage(string $albumUri): void
	{
		$album     = $this->model->getAlbum($albumUri);
		$songCount = $this->model->getSongCurrentCount($albumUri);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToEditAlbum($album) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		if ($songCount >= $album['song_count'])
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleAddSongPageGet($album, $songCount);
				break;
			
			case 'POST':
				$this->handleAddSongPagePost($album, $songCount);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleAddSongPageGet(array $album, int $songCount): void
	{
		$lastSongInfo = $this->model->getLastDiscAndTrack($album['uri']);
		$currentDisc  = $lastSongInfo ? $lastSongInfo['disc_number']      : 1;
		$currentTrack = $lastSongInfo ? $lastSongInfo['track_number'] + 1 : 1;
		$isLastSong   = ($album['song_count'] - $songCount === 1);
		
		$_SESSION['add_song_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderAddSongPage($album, $currentDisc, $currentTrack, $isLastSong);
	}
	
	private function handleAddSongPagePost(array $album, int $songCount): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$discNumber         = $_POST['disc_number']             ?? null;
		$trackNumber        = $_POST['track_number']            ?? null;
		$originalName       = $_POST['original_name']           ?? null;
		$transliteratedName = $_POST['transliterated_name']     ?? null;
		$localizedName      = $_POST['localized_name']          ?? null;
		$hasVocal           = $_POST['has_vocal']               ?? null;
		$userAddedId        = $_SESSION['user']['id'];
		$userNonce          = $_POST['nonce']                   ?? null;
		$serverNonce        = $_SESSION['add_song_page']['nonce'] ?? null;
		
		$discNumber         = Parsing::parseNullableInteger($discNumber, 1);
		$trackNumber        = Parsing::parseNullableInteger($trackNumber, 1);
		$originalName       = Parsing::trimNullableString($originalName);
		$transliteratedName = Parsing::trimNullableString($transliteratedName);
		$localizedName      = Parsing::trimNullableString($localizedName);
		$hasVocal           = Parsing::parseNullableInteger($hasVocal, 0, 1);
		
		$lastSongInfo       = $this->model->getLastDiscAndTrack($album['uri']);
		$currentDiscNumber  = $lastSongInfo ? $lastSongInfo['disc_number']      : 1;
		$currentTrackNumber = $lastSongInfo ? $lastSongInfo['track_number'] + 1 : 1;
		$isLastSong         = ($album['song_count'] - $songCount === 1);
		
		$isSameDiscNextTrack   = ($discNumber === $currentDiscNumber && $trackNumber === $currentTrackNumber);
		$isNextDiscFirstTrack  = ($discNumber === $currentDiscNumber + 1 && $trackNumber === 1);
		$isFirstDisc           = ($discNumber === 1 && $currentDiscNumber === 1);
		$isFirstTrack          = ($trackNumber === 1 && $currentTrackNumber === 1);
		$isFirstDiscFirstTrack = ($isFirstDisc && $isFirstTrack);
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($discNumber, $trackNumber, $originalName, $transliteratedName, $hasVocal))
			throw HttpStatus::UnprocessableEntity->exception('At least one of not-null values was null/empty', get_defined_vars());
		
		if (!Validation::isPrintableAscii($transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('Transliterated name was not ASCII', get_defined_vars());
		
		if (!$isSameDiscNextTrack && !$isNextDiscFirstTrack && !$isFirstDiscFirstTrack)
			throw HttpStatus::UnprocessableEntity->exception('Track number or disk number was incorrect', get_defined_vars());
		
		if ($this->model->songExists($album['uri'], $originalName, $transliteratedName))
			throw HttpStatus::Conflict->exception('A duplicate was sent', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			$this->model->addSong
			(
				$album['uri'],
				$originalName,
				$transliteratedName,
				$localizedName,
				$discNumber,
				$trackNumber,
				$hasVocal,
				$userAddedId
			);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$songCount++;
		
		if ($songCount === $album['song_count'])
			$this->handleRedirect(Http::buildPath($this->language, 'album', $album['uri']));
		else
			$this->handleRedirect(Http::buildPath($this->language, 'album', $album['uri'], 'add-song'));
		
		unset($_SESSION['add_song_page']);
	}
	
	final public function handleAddLyricsPage(string $albumUri, string $songUri): void
	{
		$album = $this->model->getAlbum($albumUri);
		$song  = $this->model->getSong($albumUri, $songUri);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (!$song)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewSong($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToAddLyrics($song) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		if (!$song['has_vocal'] || $song['lyrics'] || $song['original_song_id'])
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleAddLyricsPageGet($album, $song);
				break;
			
			case 'POST':
				$this->handleAddLyricsPagePost($album, $song);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleAddLyricsPageGet(array $album, array $song): void
	{
		$artists = $this->model->getArtists
		(
			select:  ['a.original_name', 'a.transliterated_name', 'a.localized_name', 'a.id'],
			orderBy: ['a.transliterated_name']
		);
		$characters = $this->model->getCharacters
		(
			select:  ['c.original_name', 'c.transliterated_name', 'c.localized_name', 'c.id'],
			orderBy: ['c.transliterated_name']
		);
		$languages = $this->model->getLanguages
		(
			select:  ['own_name', 'name_'.$this->language],
			orderBy: ['name_'.$this->language]
		);
		$originals = $this->model->getSongs
		(
			select:     ['sn.original_name', 'sn.transliterated_name', 'sn.localized_name', 'sn.id'],
			hasVocal:   true,
			isOriginal: true,
			excludeId:  $song['id'],
			orderBy:    ['sn.transliterated_name']
		);
		$tags = $this->model->getSongTags
		(
			select:  ['name_'.$this->language.', id'],
			orderBy: ['name_'.$this->language]
		);
		
		$_SESSION['add_lyrics_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderAddLyricsPage
		(
			$album,
			$song,
			$artists,
			$characters,
			$originals,
			$languages,
			$tags
		);
	}
	
	private function handleAddLyricsPagePost(array $album, array $song): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$artistIds         = $_POST['artist_ids']                  ?? [];
		$characterIds      = $_POST['character_ids']               ?? [];
		$originalSongId    = $_POST['original_song_id']            ?? null;
		$languageIds       = $_POST['language_ids']                ?? [];
		$lyrics            = $_POST['lyrics']                      ?? null;
		$notes             = $_POST['notes']                       ?? null;
		$tagIds            = $_POST['tag_ids']                     ?? [];
		$userAddedId       = $_SESSION['user']['id'];
		$userNonce         = $_POST['nonce']                       ?? null;
		$serverNonce       = $_SESSION['add_lyrics_page']['nonce'] ?? null;
		
		$artistIds         = Parsing::parseNullableIntegerArray($artistIds, 1);
		$characterIds      = Parsing::parseNullableIntegerArray($characterIds, 1);
		$originalSongId    = Parsing::parseNullableInteger($originalSongId, 1);
		$languageIds       = Parsing::parseNullableIntegerArray($languageIds, 1);
		$lyrics            = Parsing::trimNullableText($lyrics);
		$notes             = Parsing::trimNullableText($notes);
		$tagIds            = Parsing::parseNullableIntegerArray($tagIds, 1);
		
		$allArtistIds      = $this->model->getArtists(select: ['a.id']);
		$allArtistIds      = array_column($allArtistIds, 'id');
		$allCharacterIds   = $this->model->getCharacters(select: ['c.id']);
		$allCharacterIds   = array_column($allCharacterIds, 'id');
		$allCharacterIds[] = null;
		$allLanguageIds    = $this->model->getLanguages(select: ['lg.id']);
		$allLanguageIds    = array_column($allLanguageIds, 'id');
		$allOriginalIds    = $this->model->getSongs
		(
			select:     ['sn.id'],
			hasVocal:   true,
			isOriginal: true,
			excludeId:  $song['id']
		);
		$allOriginalIds    = array_column($allOriginalIds, 'id');
		$allOriginalIds[]  = null;
		$allTagIds         = $this->model->getSongTags(select: ['id']);
		$allTagIds         = array_column($allTagIds, 'id');
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (count($artistIds) === 0)
			throw HttpStatus::UnprocessableEntity->exception('Artists were not provided', get_defined_vars());
		
		if (count($artistIds) !== count($characterIds))
			throw HttpStatus::UnprocessableEntity->exception('Artist count was not equal to character count', get_defined_vars());
		
		if (array_diff($artistIds, $allArtistIds))
			throw HttpStatus::UnprocessableEntity->exception('One of artistIds was invalid', get_defined_vars());
		
		if (array_diff($characterIds, $allCharacterIds))
			throw HttpStatus::UnprocessableEntity->exception('One of characterIds was invalid', get_defined_vars());
		
		if ($originalSongId && ($languageIds || $lyrics || $notes))
			throw HttpStatus::UnprocessableEntity->exception('originalSongId was set along with language, lyrics, notes', get_defined_vars());
		
		if (!$originalSongId && (!$languageIds || !$lyrics))
			throw HttpStatus::UnprocessableEntity->exception('None of originalSongId, languageId, lyrics was set', get_defined_vars());
		
		if ($originalSongId && !in_array($originalSongId, $allOriginalIds))
			throw HttpStatus::UnprocessableEntity->exception('originalSongId was invalid', get_defined_vars());
		
		if ($languageIds && array_diff($languageIds, $allLanguageIds))
			throw HttpStatus::UnprocessableEntity->exception('One of languageIds was invalid', get_defined_vars());
		
		if ($tagIds && array_diff($tagIds, $allTagIds))
			throw HttpStatus::UnprocessableEntity->exception('One of tagIds was invalid', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			$this->model->addLyrics
			(
				$album['uri'],
				$song['uri'],
				$originalSongId,
				$lyrics,
				$notes,
				$userAddedId
			);
			
			foreach ($languageIds as $languageId)
				$this->model->addSongLanguageRelation($song['id'], $languageId, $userAddedId);
			
			foreach (array_combine($artistIds, $characterIds) as $artistId => $characterId)
				$this->model->addSongArtistCharacterRelation($song['id'], $artistId, $characterId, $userAddedId);
			
			foreach ($tagIds as $tagId)
				$this->model->addSongTagRelation($song['id'], $tagId, $userAddedId);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$link = Http::buildPath($this->language, 'album', $album['uri'], 'song', $song['uri']);
		$this->handleRedirect($link);
		
		unset($_SESSION['add_lyrics_page']);
	}
	
	final public function handleAddTranslationPage(string $albumUri, string $songUri): void
	{
		$album = $this->model->getAlbum($albumUri);
		$song  = $this->model->getSong($albumUri, $songUri);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (!$song)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewSong($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewLyrics($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (!$song['has_vocal'] || !$song['has_lyrics'] || $song['original_song_id'])
			throw HttpStatus::Forbidden->exception();
		
		if (RoleManager::getStateToAddTranslation() !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleAddTranslationPageGet($album, $song);
				break;
			
			case 'POST':
				$this->handleAddTranslationPagePost($album, $song);
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleAddTranslationPageGet(array $album, array $song): void
	{
		$languages = $this->model->getLanguages
		(
			select:
			[
				'name_'.$this->language.' AS language_name_'.$this->language,
				'id',
				'own_name                 AS language_own_name'
			],
			orderBy: ['name_'.$this->language]
		);
		$translationsByUser = $this->model->getTranslations
		(
			select:       ['lg.id as language_id'],
			albumUri:     $album['uri'],
			songUri:      $song['uri'],
			userAddedUri: $_SESSION['user']['username']
		);
		
		$_SESSION['add_translation_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderAddTranslationPage($album, $song, $languages, $translationsByUser);
	}
	
	private function handleAddTranslationPagePost(array $album, array $song): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$languageId           = $_POST['translation_language_id']          ?? null;
		$name                 = $_POST['translation_name']                 ?? null;
		$lyrics               = $_POST['translation_lyrics']               ?? null;
		$notes                = $_POST['translation_notes']                ?? null;
		$userAddedId          = $_SESSION['user']['id'];
		$userNonce            = $_POST['nonce']                            ?? null;
		$serverNonce          = $_SESSION['add_translation_page']['nonce'] ?? null;
		
		$languageId           = Parsing::parseNullableInteger($languageId, 1);
		$name                 = Parsing::trimNullableString($name);
		$lyrics               = Parsing::trimNullableText($lyrics);
		$notes                = Parsing::trimNullableText($notes);
		
		$translationsByUser   = $this->model->getTranslations
		(
			select:       ['lg.id as language_id'],
			albumUri:     $album['uri'],
			songUri:      $song['uri'],
			userAddedUri: $_SESSION['user']['username']
		);
		
		$allLanguages       = $this->model->getLanguages();
		$allLanguages       = array_column($allLanguages, 'language_id');
		$forbiddenLanguages = array_column($translationsByUser, 'language_id');
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($name, $lyrics, $languageId))
			throw HttpStatus::UnprocessableEntity->exception('At least one of not-null values was null/empty', get_defined_vars());
		
		if (!in_array($languageId, $allLanguages))
			throw HttpStatus::UnprocessableEntity->exception('languageId was invalid', get_defined_vars());
		
		if (in_array($languageId, $forbiddenLanguages))
			throw HttpStatus::UnprocessableEntity->exception('languageId was forbidden', get_defined_vars());
		
		if ($this->model->translationExists($album['uri'], $song['uri'], $languageId, $userAddedId))
			throw HttpStatus::Conflict->exception('A duplicate was sent', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			[$translationId, $translationUri] = $this->model->addTranslation
			(
				$album['uri'],
				$song['uri'],
				$name,
				$languageId,
				$lyrics,
				$notes,
				$userAddedId
			);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$link = Http::buildPath($this->language, 'album', $album['uri'], 'song', $song['uri'], 'translation', $translationUri);
		$this->handleRedirect($link);
		
		unset($_SESSION['add_translation_page']);
	}
	
	final public function handleEditGamePage(string $gameUri): void
	{
		$game = $this->model->getGame($gameUri);
		
		if (!$game)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewGame($game) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToEditGame($game) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleEditGamePageGet($game);
				break;
			
			case 'POST':
				$this->handleEditGamePagePost($game);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleEditGamePageGet(array $game): void
	{
		$relatedAlbums = $this->model->getAlbums
		(
			select:
			[
				'a.original_name',
				'a.transliterated_name',
				'a.localized_name',
				'a.id',
				'gar.status AS game_album_relation_status'
			],
			gameUri: $game['uri']
		);
		$relatedCharacters = $this->model->getCharacters
		(
			select:
			[
				'c.original_name',
				'c.transliterated_name',
				'c.localized_name',
				'c.id',
				'cgr.status AS character_game_relation_status'
			],
			gameUri: $game['uri']
		);
		$allAlbums = $this->model->getAlbums
		(
			select:
			[
				'a.original_name',
				'a.transliterated_name',
				'a.localized_name',
				'a.id'
			]
		);
		$allCharacters = $this->model->getCharacters
		(
			select:
			[
				'c.original_name',
				'c.transliterated_name',
				'c.localized_name',
				'c.id'
			]
		);
		
		$_SESSION['edit_game_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderEditGamePage
		(
			$game,
			$relatedAlbums,
			$relatedCharacters,
			$allAlbums,
			$allCharacters
		);
	}
	
	private function handleEditGamePagePost(array $game): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$originalName         = $_POST['original_name']              ?? null;
		$transliteratedName   = $_POST['transliterated_name']        ?? null;
		$localizedName        = $_POST['localized_name']             ?? null;
		$logo                 = $_FILES['logo']                      ?? null;
		$vndbLink             = $_POST['vndb_link']                  ?? null;
		$albumIds             = $_POST['album_ids']                  ?? [];
		$characterIds         = $_POST['character_ids']              ?? [];
		$userUpdatedId        = $_SESSION['user']['id'];
		$userNonce            = $_POST['nonce']                      ?? null;
		$serverNonce          = $_SESSION['edit_game_page']['nonce'] ?? null;
		
		$originalName         = Parsing::trimNullableString($originalName);
		$transliteratedName   = Parsing::trimNullableString($transliteratedName);
		$localizedName        = Parsing::trimNullableString($localizedName);
		$logo                 = Parsing::getNullableFile($logo);
		$vndbId               = Parsing::parseNullableVndbId($vndbLink, 'v');
		$albumIds             = Parsing::parseNullableIntegerArray($albumIds, 1);
		$albumIds             = Parsing::removeNullValues($albumIds);
		$characterIds         = Parsing::parseNullableIntegerArray($characterIds, 1);
		$characterIds         = Parsing::removeNullValues($characterIds);
		
		$allAlbumIds          = $this->model->getAlbums(select: ['a.id']);
		$allAlbumIds          = array_column($allAlbumIds, 'id');
		$currentAlbumIds      = $this->model->getAlbums(select: ['a.id'], gameUri: $game['uri']);
		$currentAlbumIds      = array_column($currentAlbumIds, 'id');
		$albumIdsToAdd        = array_diff($albumIds, $currentAlbumIds);
		$albumIdsToDelete     = array_diff($currentAlbumIds, $albumIds);
		
		$allCharacterIds      = $this->model->getCharacters(select: ['c.id']);
		$allCharacterIds      = array_column($allCharacterIds, 'id');
		$currentCharacterIds  = $this->model->getCharacters(select: ['c.id'], gameUri: $game['uri']);
		$currentCharacterIds  = array_column($currentCharacterIds, 'id');
		$characterIdsToAdd    = array_diff($characterIds, $currentCharacterIds);
		$characterIdsToDelete = array_diff($currentCharacterIds, $characterIds);
		
		if (Validation::haveNullOrEmpty($originalName, $transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('At least one of not-null values was null/empty', get_defined_vars());
		
		if (!Validation::isPrintableAscii($transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('transliteratedName was not ASCII', get_defined_vars());
		
		if (array_diff($albumIds, $allAlbumIds))
			throw HttpStatus::UnprocessableEntity->exception('languageId was forbidden', get_defined_vars());
		
		if (array_diff($characterIds, $allCharacterIds))
			throw HttpStatus::UnprocessableEntity->exception('At least one of characterIds was invalid', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			[$gameId, $gameUri] = $this->model->updateGame
			(
				$game['uri'],
				$originalName, 
				$transliteratedName,
				$localizedName,
				$logo,
				$vndbId,
				$userUpdatedId
			);
			
			foreach ($albumIdsToAdd as $albumId)
				$this->model->addGameAlbumRelation($gameId, $albumId, $userUpdatedId);
			
			foreach ($albumIdsToDelete as $albumId)
				$this->model->deleteGameAlbumRelation($gameId, $albumId, 'unchecked');
			
			foreach ($characterIdsToAdd as $characterId)
				$this->model->addCharacterGameRelation($characterId, $gameId, $userUpdatedId);
			
			foreach ($characterIdsToDelete as $characterId)
				$this->model->deleteCharacterGameRelation($characterId, $gameId, 'unchecked');
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$link = Http::buildPath($this->language, 'game', $gameUri);
		$this->handleRedirect($link);
		
		unset($_SESSION['edit_game_page']);
	}
	
	final public function handleEditAlbumPage(string $albumUri): void
	{
		$album = $this->model->getAlbum($albumUri);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToEditAlbum($album) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleEditAlbumPageGet($album);
				break;
			
			case 'POST':
				$this->handleEditAlbumPagePost($album);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleEditAlbumPageGet(array $album): void
	{
		$relatedGames = $this->model->getGames
		(
			select:
			[
				'g.original_name',
				'g.transliterated_name',
				'g.localized_name',
				'g.id',
				'gar.status AS game_album_relation_status'
			],
			albumUri: $album['uri']
		);
		$allGames = $this->model->getGames
		(
			select:
			[
				'g.original_name',
				'g.transliterated_name',
				'g.localized_name',
				'g.id'
			]
		);
		$currentSongCount = $this->model->getSongCurrentCount($album['uri']);
		
		$_SESSION['edit_album_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderEditAlbumPage
		(
			$album,
			$relatedGames,
			$currentSongCount,
			$allGames
		);
	}
	
	private function handleEditAlbumPagePost(array $album): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$originalName        = $_POST['original_name']               ?? null;
		$transliteratedName  = $_POST['transliterated_name']         ?? null;
		$localizedName       = $_POST['localized_name']              ?? null;
		$cover               = $_FILES['cover']                      ?? null;
		$vgmdbLink           = $_POST['vgmdb_link']                  ?? null;
		$songCount           = $_POST['song_count']                  ?? null;
		$gameIds             = $_POST['game_ids']                    ?? [];
		$userUpdatedId       = $_SESSION['user']['id'];
		$userNonce           = $_POST['nonce']                       ?? null;
		$serverNonce         = $_SESSION['edit_album_page']['nonce'] ?? null;
		
		$originalName        = Parsing::trimNullableString($originalName);
		$transliteratedName  = Parsing::trimNullableString($transliteratedName);
		$localizedName       = Parsing::trimNullableString($localizedName);
		$cover               = Parsing::getNullableFile($cover);
		$vgmdbId             = Parsing::parseNullableVgmdbId($vgmdbLink, 'album');
		$songCount           = Parsing::parseNullableInteger($songCount, 1);
		$gameIds             = Parsing::parseNullableIntegerArray($gameIds, 1);
		$gameIds             = Parsing::removeNullValues($gameIds);
		
		$allGameIds          = $this->model->getGames(select: ['g.id']);
		$allGameIds          = array_column($allGameIds, 'id');
		$currentGameIds      = $this->model->getGames(select: ['g.id'], albumUri: $album['uri']);
		$currentGameIds      = array_column($currentGameIds, 'id');
		$gameIdsToAdd        = array_diff($gameIds, $currentGameIds);
		$gameIdsToDelete     = array_diff($currentGameIds, $gameIds);
		
		$currentSongCount    = $this->model->getSongCurrentCount($album['uri']);
		
		if (Validation::haveNullOrEmpty($originalName, $transliteratedName, $songCount))
			throw HttpStatus::UnprocessableEntity->exception('At least one of not-null values was null/empty', get_defined_vars());
		
		if (!Validation::isPrintableAscii($transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('transliteratedName was not ASCII', get_defined_vars());
		
		if (array_diff($gameIds, $allGameIds))
			throw HttpStatus::UnprocessableEntity->exception('At least one of gameIds was invalid', get_defined_vars());
		
		if ($songCount < $currentSongCount)
			throw HttpStatus::UnprocessableEntity->exception('New song count was less than current', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
		
			[$albumId, $albumUri] = $this->model->updateAlbum
			(
				$album['uri'],
				$originalName,
				$transliteratedName,
				$localizedName,
				$cover,
				$vgmdbId,
				$songCount,
				$userUpdatedId
			);
			
			foreach ($gameIdsToAdd as $gameId)
				$this->model->addGameAlbumRelation($gameId, $albumId, $userUpdatedId);
			
			foreach ($gameIdsToDelete as $gameId)
				$this->model->deleteGameAlbumRelation($gameId, $albumId, 'unchecked');
		
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$link = Http::buildPath($this->language, 'album', $albumUri);
		$this->handleRedirect($link);
		
		unset($_SESSION['edit_album_page']);
	}
	
	final public function handleEditArtistPage(string $artistUri): void
	{
		$artist = $this->model->getArtist($artistUri);
		
		if (!$artist)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewArtist($artist) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToEditArtist($artist) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleEditArtistPageGet($artist);
				break;
			
			case 'POST':
				$this->handleEditArtistPagePost($artist);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleEditArtistPageGet(array $artist): void
	{
		$originalArtists = $this->model->getArtists
		(
			select:
			[
				'a.original_name',
				'a.transliterated_name',
				'a.localized_name',
				'a.id'
			],
			mayBeAlias: false
		);
		
		$_SESSION['edit_artist_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderEditArtistPage($artist, $originalArtists);
	}
	
	private function handleEditArtistPagePost(array $artist): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$originalName        = $_POST['original_name']                ?? null;
		$transliteratedName  = $_POST['transliterated_name']          ?? null;
		$localizedName       = $_POST['localized_name']               ?? null;
		$photo               = $_FILES['photo']                       ?? null;
		$vgmdbLink           = $_POST['vgmdb_link']                   ?? null;
		$aliasOfId           = $_POST['original_artist_id']           ?? null;
		$userUpdatedId       = $_SESSION['user']['id'];
		$userNonce           = $_POST['nonce']                        ?? null;
		$serverNonce         = $_SESSION['edit_artist_page']['nonce'] ?? null;
		
		$originalName        = Parsing::trimNullableString($originalName);
		$transliteratedName  = Parsing::trimNullableString($transliteratedName);
		$localizedName       = Parsing::trimNullableString($localizedName);
		$photo               = Parsing::getNullableFile($photo);
		$vgmdbId             = Parsing::parseNullableVgmdbId($vgmdbLink, 'artist');
		$aliasOfId           = Parsing::parseNullableInteger($aliasOfId, 1);
		
		$originalArtists     = $this->model->getArtists(select: ['a.id'], mayBeAlias: false);
		$originalArtists     = array_column($originalArtists, 'id');
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($originalName, $transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('At least one of not-null values was null/empty', get_defined_vars());
		
		if (!Validation::isPrintableAscii($transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('transliteratedName was not ASCII', get_defined_vars());
		
		if ($aliasOfId && !in_array($aliasOfId, $originalArtists))
			throw HttpStatus::UnprocessableEntity->exception('aliasOfId was invalid', get_defined_vars());
		
		if ($aliasOfId === $artist['id'])
			throw HttpStatus::UnprocessableEntity->exception('aliasOfId caused self-reference', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			[$artistId, $artistUri] = $this->model->updateArtist
			(
				$artist['uri'],
				$originalName,
				$transliteratedName,
				$localizedName,
				$photo,
				$vgmdbId,
				$aliasOfId,
				$userUpdatedId
			);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$link = Http::buildPath($this->language, 'artist', $artistUri);
		$this->handleRedirect($link);
		
		unset($_SESSION['edit_artist_page']);
	}
	
	final public function handleEditCharacterPage(string $characterUri): void
	{
		$character = $this->model->getCharacter($characterUri);
		
		if (!$character)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewCharacter($character) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToEditCharacter($character) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleEditCharacterPageGet($character);
				break;
			
			case 'POST':
				$this->handleEditCharacterPagePost($character);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleEditCharacterPageGet(array $character): void
	{
		$relatedGames = $this->model->getGames
		(
			select:
			[
				'g.original_name',
				'g.transliterated_name',
				'g.localized_name',
				'g.id',
				'cgr.status AS character_game_relation_status'
			],
			characterUri: $character['uri']
		);
		$allGames = $this->model->getGames
		(
			select:
			[
				'g.original_name',
				'g.transliterated_name',
				'g.localized_name',
				'g.id'
			]
		);
		
		$_SESSION['edit_character_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderEditCharacterPage($character, $relatedGames, $allGames);
	}
	
	private function handleEditCharacterPagePost(array $character): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$originalName        = $_POST['original_name']                   ?? null;
		$transliteratedName  = $_POST['transliterated_name']             ?? null;
		$localizedName       = $_POST['localized_name']                  ?? null;
		$image               = $_FILES['image']                          ?? null;
		$vndbLink            = $_POST['vndb_link']                       ?? null;
		$gameIds             = $_POST['game_ids']                        ?? [];
		$userUpdatedId       = $_SESSION['user']['id'];
		$userNonce           = $_POST['nonce']                           ?? null;
		$serverNonce         = $_SESSION['edit_character_page']['nonce'] ?? null;
		
		$originalName        = Parsing::trimNullableString($originalName);
		$transliteratedName  = Parsing::trimNullableString($transliteratedName);
		$localizedName       = Parsing::trimNullableString($localizedName);
		$image               = Parsing::getNullableFile($image);
		$vndbId              = Parsing::parseNullableVndbId($vndbLink, 'c');
		$gameIds             = Parsing::parseNullableIntegerArray($gameIds, 1);
		$gameIds             = Parsing::removeNullValues($gameIds);
		
		$allGameIds          = $this->model->getGames(select: ['g.id']);
		$allGameIds          = array_column($allGameIds, 'id');
		$currentGameIds      = $this->model->getGames(select: ['g.id'], characterUri: $character['uri']);
		$currentGameIds      = array_column($currentGameIds, 'id');
		$gameIdsToAdd        = array_diff($gameIds, $currentGameIds);
		$gameIdsToDelete     = array_diff($currentGameIds, $gameIds);
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($originalName, $transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('At least one of not-null values was null/empty', get_defined_vars());
		
		if (!Validation::isPrintableAscii($transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('transliteratedName was not ASCII', get_defined_vars());
		
		if (array_diff($gameIds, $allGameIds))
			throw HttpStatus::UnprocessableEntity->exception('At least one of gameIds was invalid', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			[$characterId, $characterUri] = $this->model->updateCharacter
			(
				$character['uri'],
				$originalName,
				$transliteratedName,
				$localizedName,
				$image,
				$vndbId,
				$userUpdatedId
			);
			
			foreach ($gameIdsToAdd as $gameId)
				$this->model->addCharacterGameRelation($characterId, $gameId, $userUpdatedId);
			
			foreach ($gameIdsToDelete as $gameId)
				$this->model->deleteCharacterGameRelation($characterId, $gameId, 'unchecked');
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$link = Http::buildPath($this->language, 'character', $characterUri);
		$this->handleRedirect($link);
		
		unset($_SESSION['edit_character_page']);
	}
	
	final public function handleEditSongPage(string $albumUri, string $songUri): void
	{
		$album = $this->model->getAlbum($albumUri);
		$song  = $this->model->getSong($albumUri, $songUri);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (!$song)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToEditAlbum($album) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleEditSongPageGet($album, $song);
				break;
			
			case 'POST':
				$this->handleEditSongPagePost($album, $song);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleEditSongPageGet(array $album, array $song): void
	{
		$_SESSION['edit_song_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderEditSongPage($album, $song);
	}
	
	private function handleEditSongPagePost(array $album, array $song): void
	{	
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$originalName       = $_POST['original_name']              ?? null;
		$transliteratedName = $_POST['transliterated_name']        ?? null;
		$localizedName      = $_POST['localized_name']             ?? null;
		$hasVocal           = $_POST['has_vocal']                  ?? null;
		$userUpdatedId      = $_SESSION['user']['id'];
		$userNonce          = $_POST['nonce']                      ?? null;
		$serverNonce        = $_SESSION['edit_song_page']['nonce'] ?? null;
		
		$originalName       = Parsing::trimNullableString($originalName);
		$transliteratedName = Parsing::trimNullableString($transliteratedName);
		$localizedName      = Parsing::trimNullableString($localizedName);
		$hasVocal           = Parsing::parseNullableInteger($hasVocal, 0, 1);
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($originalName, $transliteratedName, $hasVocal))
			throw HttpStatus::UnprocessableEntity->exception('At least one of not-null values was null/empty', get_defined_vars());
		
		if (!Validation::isPrintableAscii($transliteratedName))
			throw HttpStatus::UnprocessableEntity->exception('transliteratedName was not ASCII', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			$this->model->updateSong
			(
				$album['uri'],
				$song['uri'],
				$originalName,
				$transliteratedName,
				$localizedName,
				$song['disc_number'],
				$song['track_number'],
				$hasVocal,
				$userUpdatedId
			);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$link = Http::buildPath($this->language, 'album', $album['uri']);
		$this->handleRedirect($link);
		
		unset($_SESSION['edit_song_page']);
	}
	
	final public function handleEditLyricsPage(string $albumUri, string $songUri): void
	{
		$album = $this->model->getAlbum($albumUri);
		$song  = $this->model->getSong($albumUri, $songUri);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (!$song)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewSong($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewLyrics($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToEditLyrics($song) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		if (!$song['has_vocal'])
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleEditLyricsPageGet($album, $song);
				break;
			
			case 'POST':
				$this->handleEditLyricsPagePost($album, $song);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleEditLyricsPageGet(array $album, array $song): void
	{
		$relatedPerformers = $this->model->getPerformers
		(
			select:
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
			],
			albumUri: $album['uri'],
			songUri:  $song['uri'],
			orderBy:  ['ch.transliterated_name', 'ar.transliterated_name']
		);
		$relatedLanguages = $this->model->getLanguages
		(
			select:
			[
				'lg.name_'.$this->language.' AS language_name_'.$this->language,
				'lg.id                       AS language_id',
				'slr.status                  AS song_language_relation_status'
			],
			songId:  $song['id'],
			orderBy: ['lg.name_'.$this->language]
		);
		$relatedTags = $this->model->getSongTags
		(
			select:  ['t.id', 't.name_'.$this->language, 'str.status'],
			songId:  $song['id'],
			orderBy: ['t.name_'.$this->language]
		);
		
		$artists = $this->model->getArtists
		(
			select:
			[
				'a.id                  AS artist_id',
				'a.original_name       AS artist_original_name',
				'a.transliterated_name AS artist_transliterated_name',
				'a.localized_name      AS artist_localized_name',
			]
		);
		$characters = $this->model->getCharacters
		(
			select:
			[
				'c.id                  AS character_id',
				'c.original_name       AS character_original_name',
				'c.transliterated_name AS character_transliterated_name',
				'c.localized_name      AS character_localized_name',
			]
		);
		$languages = $this->model->getLanguages
		(
			select:  ['own_name', 'name_'.$this->language],
			orderBy: ['name_'.$this->language]
		);
		$originals = $this->model->getSongs
		(
			select:
			[
				'sn.id',
				'sn.original_name',
				'sn.transliterated_name',
				'sn.localized_name',
			],
			hasVocal:   true,
			isOriginal: true,
			excludeId:  $song['id'],
			orderBy:    ['sn.transliterated_name']
		);
		$tags = $this->model->getSongTags
		(
			select:  ['t.id', 'name_'.$this->language],
			orderBy: ['name_'.$this->language]
		);
		
		$_SESSION['edit_lyrics_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderEditLyricsPage
		(
			$album,
			$song,
			$relatedPerformers,
			$relatedLanguages,
			$relatedTags,
			$artists,
			$characters,
			$originals,
			$languages,
			$tags
		);
	}
	
	private function handleEditLyricsPagePost(array $album, array $song): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$artistIds            = $_POST['artist_ids']                   ?? [];
		$characterIds         = $_POST['character_ids']                ?? [];
		$originalSongId       = $_POST['original_song_id']             ?? null;
		$languageIds          = $_POST['language_ids']                 ?? [];
		$lyrics               = $_POST['lyrics']                       ?? null;
		$notes                = $_POST['notes']                        ?? null;
		$tagIds               = $_POST['tag_ids']                      ?? [];
		$userUpdatedId        = $_SESSION['user']['id'];
		$userNonce            = $_POST['nonce']                        ?? null;
		$serverNonce          = $_SESSION['edit_lyrics_page']['nonce'] ?? null;
		
		$artistIds            = Parsing::parseNullableIntegerArray($artistIds, 1);
		$characterIds         = Parsing::parseNullableIntegerArray($characterIds, 1);
		$originalSongId       = Parsing::parseNullableInteger($originalSongId, 1);
		$languageIds          = Parsing::parseNullableIntegerArray($languageIds, 1);
		$lyrics               = Parsing::trimNullableText($lyrics);
		$notes                = Parsing::trimNullableText($notes);
		$tagIds               = Parsing::parseNullableIntegerArray($tagIds, 1);
		
		$allLanguageIds       = $this->model->getLanguages(select: ['lg.id']);
		$allLanguageIds       = array_column($allLanguageIds, 'id');
		$allOriginalIds       = $this->model->getSongs
		(
			select:     ['sn.id'],
			hasVocal:   true,
			isOriginal: true,
			excludeId:  $song['id']
		);
		$allOriginalIds       = array_column($allOriginalIds, 'id');
		$allOriginalIds[]     = null;
		$allTagIds            = $this->model->getSongTags(select: ['t.id']);
		$allTagIds            = array_column($allTagIds, 'id');
		$allArtistIds         = $this->model->getArtists(select: ['a.id']);
		$allArtistIds         = array_column($allArtistIds, 'id');
		$allCharacterIds      = $this->model->getCharacters(select: ['c.id']);
		$allCharacterIds      = array_column($allCharacterIds, 'id');
		$allCharacterIds[]    = null;
		
		$performerIds         = [];
		for ($i = 0; $i < count($artistIds); $i++)
			$performerIds[] = ['artist_id' => $artistIds[$i], 'character_id' => $characterIds[$i]];
		
		$currentPerformerIds  = $this->model->getPerformers(albumUri: $album['uri'], songUri: $song['uri'], fetchMinInfo: true);
		$currentPerformerIds  = array_map
		(
			function ($array)
			{
				return ['artist_id' => $array['artist_id'], 'character_id' => $array['character_id']];
			},
			$currentPerformerIds
		);
		$performerIdsToAdd    = array_udiff
		(
			$performerIds,
			$currentPerformerIds,
			function ($a, $b)
			{
				return $a <=> $b;
			}
		);
		$performerIdsToDelete = array_udiff
		(
			$currentPerformerIds,
			$performerIds,
			function ($a, $b)
			{
				return $a <=> $b;
			}
		);
		
		$currentLanguageIds   = $this->model->getLanguages
		(
			fetchMinInfo: true,
			songId:       $song['id']
		);
		$currentLanguageIds   = array_column($currentLanguageIds, 'language_id');
		$languageIdsToAdd     = array_udiff
		(
			$languageIds,
			$currentLanguageIds,
			function ($a, $b)
			{
				return $a <=> $b;
			}
		);
		$languageIdsToDelete  = array_udiff
		(
			$currentLanguageIds,
			$languageIds,
			function ($a, $b)
			{
				return $a <=> $b;
			}
		);
		
		$currentTagIds        = $this->model->getSongTags
		(
			select: ['t.id'],
			songId: $song['id']
		);
		$currentTagIds        = array_column($currentTagIds, 'id');
		$tagIdsToAdd          = array_udiff
		(
			$tagIds,
			$currentTagIds,
			function ($a, $b)
			{
				return $a <=> $b;
			}
		);
		$tagIdsToDelete       = array_udiff
		(
			$currentTagIds,
			$tagIds,
			function ($a, $b)
			{
				return $a <=> $b;
			}
		);
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (count($artistIds) !== count($characterIds))
			throw HttpStatus::UnprocessableEntity->exception('Artist count was not equal to character count', get_defined_vars());
		
		if (array_diff($artistIds, $allArtistIds))
			throw HttpStatus::UnprocessableEntity->exception('One of artistIds was invalid', get_defined_vars());
		
		if (array_diff($characterIds, $allCharacterIds))
			throw HttpStatus::UnprocessableEntity->exception('One of characterIds was invalid', get_defined_vars());
		
		if ($originalSongId && ($languageIds || $lyrics || $notes))
			throw HttpStatus::UnprocessableEntity->exception('originalSongId was set along with language, lyrics, notes', get_defined_vars());
		
		if (!$originalSongId && (!$languageIds || !$lyrics))
			throw HttpStatus::UnprocessableEntity->exception('None of originalSongId, languageId, lyrics was set', get_defined_vars());
		
		if ($originalSongId && !in_array($originalSongId, $allOriginalIds))
			throw HttpStatus::UnprocessableEntity->exception('originalSongId was invalid', get_defined_vars());
		
		if ($languageIds && array_diff($languageIds, $allLanguageIds))
			throw HttpStatus::UnprocessableEntity->exception('One of languageIds was invalid', get_defined_vars());
		
		if ($tagIds && array_diff($tagIds, $allTagIds))
			throw HttpStatus::UnprocessableEntity->exception('One of tagIds was invalid', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			$this->model->updateLyrics
			(
				$album['uri'],
				$song['uri'],
				$originalSongId,
				$lyrics,
				$notes,
				$userUpdatedId
			);
			
			foreach ($languageIdsToDelete as $languageId)
				$this->model->deleteSongLanguageRelation($song['id'], $languageId, 'unchecked');
			
			foreach ($languageIdsToAdd as $languageId)
				$this->model->addSongLanguageRelation($song['id'], $languageId, $userUpdatedId);
			
			foreach ($performerIdsToDelete as $performerId)
				$this->model->deleteSongArtistCharacterRelation($song['id'], $performerId['artist_id'], $performerId['character_id'], 'unchecked');
			
			foreach ($performerIdsToAdd as $performerId)
				$this->model->addSongArtistCharacterRelation($song['id'], $performerId['artist_id'], $performerId['character_id'], $userUpdatedId);
			
			foreach ($tagIdsToDelete as $tagId)
				$this->model->deleteSongTagRelation($song['id'], $tagId, 'unchecked');
			
			foreach ($tagIdsToAdd as $tagId)
				$this->model->addSongTagRelation($song['id'], $tagId, $userUpdatedId);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$link = Http::buildPath($this->language, 'album', $album['uri'], 'song', $song['uri']);
		$this->handleRedirect($link);
		
		unset($_SESSION['edit_lyrics_page']);
	}
	
	final public function handleEditTranslationPage(string $albumUri, string $songUri, string $translationUri): void
	{
		$album       = $this->model->getAlbum($albumUri);
		$song        = $this->model->getSong($albumUri, $songUri);
		$translation = $this->model->getTranslation($albumUri, $songUri, $translationUri);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (!$song)
			throw HttpStatus::NotFound->exception();
		
		if (!$translation)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewSong($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewLyrics($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewTranslation($translation) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToEditTranslation($translation) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		if (!$song['has_vocal'] || !$song['lyrics'] || $song['original_song_id'])
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleEditTranslationPageGet($album, $song, $translation);
				break;
			
			case 'POST':
				$this->handleEditTranslationPagePost($album, $song, $translation);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleEditTranslationPageGet(array $album, array $song, array $translation): void
	{
		$_SESSION['edit_translation_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderEditTranslationPage($album, $song, $translation);
	}
	
	private function handleEditTranslationPagePost(array $album, array $song, array $translation): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$name          = $_POST['translation_name']                  ?? null;
		$lyrics        = $_POST['translation_lyrics']                ?? null;
		$notes         = $_POST['translation_notes']                 ?? null;
		$userUpdatedId = $_SESSION['user']['id'];
		$userNonce     = $_POST['nonce']                             ?? null;
		$serverNonce   = $_SESSION['edit_translation_page']['nonce'] ?? null;
		
		$name          = Parsing::trimNullableString($name);
		$lyrics        = Parsing::trimNullableText($lyrics);
		$notes         = Parsing::trimNullableText($notes);
		
		if (Validation::haveNullOrEmpty($name, $lyrics))
			throw HttpStatus::UnprocessableEntity->exception('At least one of not-null values was null/empty', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			$this->model->updateTranslation
			(
				$album['uri'],
				$song['uri'],
				$translation['uri'],
				$name,
				$lyrics,
				$notes,
				$userUpdatedId
			);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$link = Http::buildPath($this->language, 'album', $album['uri'], 'song', $song['uri'], 'translation', $translation['uri']);
		$this->handleRedirect($link);
		
		unset($_SESSION['edit_translation_page']);
	}
	
	final public function handleDeleteGamePage(string $gameUri): void
	{
		$game = $this->model->getGame($gameUri);
		
		if (!$game)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewGame($game) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToDeleteGame($game) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleDeleteGamePageGet($game);
				break;
			
			case 'POST':
				$this->handleDeleteGamePagePost($game);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleDeleteGamePageGet(array $game): void
	{
		$_SESSION['delete_game_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderDeleteGamePage($game);
	}
	
	private function handleDeleteGamePagePost(array $game): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$requestConfirmed = $_POST['confirmation']                 ?? null;
		$userNonce        = $_POST['nonce']                        ?? null;
		$serverNonce      = $_SESSION['delete_game_page']['nonce'] ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (!$requestConfirmed)
			throw HttpStatus::UnprocessableEntity->exception('Request was not confirmed', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			$this->model->deleteGame($game);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$path  = Http::buildPath($this->language, 'game-list');
		$query = Http::buildQuery(self::ENTITY_LIST_DEFAULT_QUERY);
		$this->handleRedirect($path.$query);
		
		unset($_SESSION['delete_game_page']);
	}
	
	final public function handleDeleteAlbumPage(string $albumUri): void
	{
		$album = $this->model->getAlbum($albumUri);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToDeleteAlbum($album) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleDeleteAlbumPageGet($album);
				break;
			
			case 'POST':
				$this->handleDeleteAlbumPagePost($album);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleDeleteAlbumPageGet(array $album): void
	{
		$_SESSION['delete_album_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderDeleteAlbumPage($album);
	}
	
	private function handleDeleteAlbumPagePost(array $album): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$requestConfirmed = $_POST['confirmation']                  ?? null;
		$userNonce        = $_POST['nonce']                         ?? null;
		$serverNonce      = $_SESSION['delete_album_page']['nonce'] ?? null;
		
		if (!$requestConfirmed)
			throw HttpStatus::UnprocessableEntity->exception('Request was not confirmed', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			$this->model->deleteAlbum($album);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$path  = Http::buildPath($this->language, 'album-list');
		$query = Http::buildQuery(self::ENTITY_LIST_DEFAULT_QUERY);
		$this->handleRedirect($path.$query);
		
		unset($_SESSION['delete_album_page']);
	}
	
	final public function handleDeleteArtistPage(string $artistUri): void
	{
		$artist = $this->model->getArtist($artistUri);
		
		if (!$artist)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewArtist($artist) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToDeleteArtist($artist) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleDeleteArtistPageGet($artist);
				break;
			
			case 'POST':
				$this->handleDeleteArtistPagePost($artist);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleDeleteArtistPageGet(array $artist): void
	{
		$_SESSION['delete_artist_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderDeleteArtistPage($artist);
	}
	
	private function handleDeleteArtistPagePost(array $artist): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$requestConfirmed = $_POST['confirmation']                   ?? null;
		$userNonce        = $_POST['nonce']                          ?? null;
		$serverNonce      = $_SESSION['delete_artist_page']['nonce'] ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (!$requestConfirmed)
			throw HttpStatus::UnprocessableEntity->exception('Request was not confirmed', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
		
			$this->model->deleteArtist($artist);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$path  = Http::buildPath($this->language, 'artist-list');
		$query = Http::buildQuery(self::ENTITY_LIST_DEFAULT_QUERY);
		$this->handleRedirect($path.$query);
		
		unset($_SESSION['delete_artist_page']);
	}
	
	final public function handleDeleteCharacterPage(string $characterUri): void
	{
		$character = $this->model->getCharacter($characterUri);
		
		if (!$character)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewCharacter($character) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToDeleteCharacter($character) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleDeleteCharacterPageGet($character);
				break;
			
			case 'POST':
				$this->handleDeleteCharacterPagePost($character);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleDeleteCharacterPageGet(array $character): void
	{
		$_SESSION['delete_character_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderDeleteCharacterPage($character);
	}
	
	private function handleDeleteCharacterPagePost(array $character): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$requestConfirmed = $_POST['confirmation']                      ?? null;
		$userNonce        = $_POST['nonce']                             ?? null;
		$serverNonce      = $_SESSION['delete_character_page']['nonce'] ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (!$requestConfirmed)
			throw HttpStatus::UnprocessableEntity->exception('Request was not confirmed', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			$this->model->deleteCharacter($character);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$path  = Http::buildPath($this->language, 'character-list');
		$query = Http::buildQuery(self::ENTITY_LIST_DEFAULT_QUERY);
		$this->handleRedirect($path.$query);
		
		unset($_SESSION['delete_character_page']);
	}
	
	final public function handleDeleteSongPage(string $albumUri, string $songUri): void
	{
		$album = $this->model->getAlbum($albumUri);
		$song  = $this->model->getSong($albumUri, $songUri);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (!$song)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToEditAlbum($album) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		if (RoleManager::getStateToViewSong($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewLyrics($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToDeleteSong($song) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		if (RoleManager::getStateToDeleteLyrics($song) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleDeleteSongPageGet($album, $song);
				break;
			
			case 'POST':
				$this->handleDeleteSongPagePost($album, $song);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleDeleteSongPageGet(array $album, array $song): void
	{
		$_SESSION['delete_song_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderDeleteSongPage($album, $song);
	}
	
	private function handleDeleteSongPagePost(array $album, array $song): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$requestConfirmed = $_POST['confirmation']                 ?? null;
		$userNonce        = $_POST['nonce']                        ?? null;
		$serverNonce      = $_SESSION['delete_song_page']['nonce'] ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (!$requestConfirmed)
			throw HttpStatus::UnprocessableEntity->exception('Request was not confirmed', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			$this->model->deleteSong($song);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$path = Http::buildPath($this->language, 'album', $album['uri']);
		$this->handleRedirect($path);
		
		unset($_SESSION['delete_song_page']);
	}
	
	final public function handleDeleteLyricsPage(string $albumUri, string $songUri): void
	{
		$album        = $this->model->getAlbum($albumUri);
		$song         = $this->model->getSong($albumUri, $songUri);
		$translations = $this->model->getTranslations
		(
			fetchMinInfo: true,
			albumUri:     $albumUri,
			songUri:      $songUri
		);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (!$song)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewSong($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewLyrics($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToDeleteLyrics($song) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		if (!$song['has_vocal'])
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleDeleteLyricsPageGet($album, $song);
				break;
			
			case 'POST':
				$this->handleDeleteLyricsPagePost($album, $song);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleDeleteLyricsPageGet(array $album, array $song): void
	{
		$_SESSION['delete_lyrics_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderDeleteLyricsPage($album, $song);
	}
	
	private function handleDeleteLyricsPagePost(array $album, array $song): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$requestConfirmed = $_POST['confirmation']                   ?? null;
		$userNonce        = $_POST['nonce']                          ?? null;
		$serverNonce      = $_SESSION['delete_lyrics_page']['nonce'] ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (!$requestConfirmed)
			throw HttpStatus::UnprocessableEntity->exception('Request was not confirmed', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			$this->model->deleteLyrics($song);
			$this->model->deleteSongArtistCharacterRelation(songId: $song['id']);
			$this->model->deleteSongLanguageRelation(songId: $song['id']);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$path = Http::buildPath($this->language, 'album', $album['uri']);
		$this->handleRedirect($path);
		
		unset($_SESSION['delete_lyrics_page']);
	}
	
	final public function handleDeleteTranslationPage(string $albumUri, string $songUri, string $translationUri): void
	{
		$album       = $this->model->getAlbum($albumUri);
		$song        = $this->model->getSong($albumUri, $songUri);
		$translation = $this->model->getTranslation($albumUri, $songUri, $translationUri);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (!$song)
			throw HttpStatus::NotFound->exception();
		
		if (!$translation)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewSong($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewLyrics($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewTranslation($translation) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToDeleteTranslation($translation) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		if (!$song['has_vocal'] || !$song['lyrics'] || $song['original_song_id'])
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleDeleteTranslationPageGet($album, $song, $translation);
				break;
			
			case 'POST':
				$this->handleDeleteTranslationPagePost($album, $song, $translation);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleDeleteTranslationPageGet(array $album, array $song, array $translation): void
	{
		$_SESSION['delete_translation_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderDeleteTranslationPage($album, $song, $translation);
	}
	
	private function handleDeleteTranslationPagePost(array $album, array $song, array $translation): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$requestConfirmed = $_POST['confirmation']                        ?? null;
		$userNonce        = $_POST['nonce']                               ?? null;
		$serverNonce      = $_SESSION['delete_translation_page']['nonce'] ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (!$requestConfirmed)
			throw HttpStatus::UnprocessableEntity->exception('Request was not confirmed', get_defined_vars());
		
		try
		{
			$this->model->beginTransaction();
			
			$this->model->deleteTranslation($translation);
			
			$this->model->commitTransaction();
		}
		catch (Throwable $e)
		{
			if ($this->model->isInTransaction())
				$this->model->rollBackTransaction();
			
			throw $e;
		}
		
		$path = Http::buildPath($this->language, 'album', $album['uri'], 'song', $song['uri']);
		$this->handleRedirect($path);
		
		unset($_SESSION['delete_translation_page']);
	}
	
	final public function handleChangeEmailPage(string $userUri): void
	{
		$user = $this->model->getUser(uri: $userUri);
		
		if (!Authorizer::isCurrentUser($user['id']) && !Authorizer::isCurrentUserAdministrator())
			throw HttpStatus::NotFound->exception();
		
		if (Authorizer::isCurrentUserViolator())
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleChangeEmailPageGet($user);
				break;
			
			case 'POST':
				$this->handleChangeEmailPagePost($user);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleChangeEmailPageGet(array $user, InputError $error = InputError::None): void
	{
		$_SESSION['change_email_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderChangeEmailPage($user, $error);
	}
	
	private function handleChangeEmailPagePost(array $user): void
	{	
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$newEmail        = $_POST['email']                         ?? null;
		$currentPassword = $_POST['current_password']              ?? null;
		$userNonce       = $_POST['nonce']                         ?? null;
		$serverNonce     = $_SESSION['change_email_page']['nonce'] ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($newEmail, $currentPassword))
			throw HttpStatus::UnprocessableEntity->exception('User data was not sent', get_defined_vars());
		
		if (!Authorizer::isCurrentUserAdministrator() && !$this->model->isPasswordCorrect($user['id'], $currentPassword))
		{
			$this->handleChangeEmailPageGet($user, InputError::IncorrectPassword);
			return;
		}
		
		if (!Validation::isEmailValid($newEmail))
		{
			$this->handleChangeEmailPageGet($user, InputError::EmailInvalid);
			return;
		}
		
		if ($this->model->isEmailRegistered($newEmail))
		{
			$this->handleChangeEmailPageGet($user, InputError::EmailTaken);
			return;
		}
		
		$this->model->updateUserData($user['id'], newEmail: $newEmail);
		
		if (!Authorizer::isCurrentUserAdministrator())
		{
			$user = $this->model->getUser(id: $user['id']);
			$this->createUserSession($user);
		}
		
		$this->handleRedirect(Http::buildPath($this->language, 'user', $user['uri']));
		
		unset($_SESSION['change_email_page']);
	}
	
	final public function handleChangeUsernamePage(string $userUri): void
	{
		$user = $this->model->getUser(uri: $userUri);
		
		if (!Authorizer::isCurrentUser($user['id']) && !Authorizer::isCurrentUserAdministrator())
			throw HttpStatus::NotFound->exception();
		
		if (Authorizer::isCurrentUserViolator())
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleChangeUsernamePageGet($user);
				break;
			
			case 'POST':
				$this->handleChangeUsernamePagePost($user);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleChangeUsernamePageGet(array $user, InputError $error = InputError::None): void
	{
		$_SESSION['change_username_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderChangeUsernamePage($user, $error);
	}
	
	private function handleChangeUsernamePagePost(array $user): void
	{	
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$newUsername     = $_POST['username']                         ?? null;
		$currentPassword = $_POST['current_password']                 ?? null;
		$userNonce       = $_POST['nonce']                            ?? null;
		$serverNonce     = $_SESSION['change_username_page']['nonce'] ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($newUsername, $currentPassword))
			throw HttpStatus::UnprocessableEntity->exception('User data was not sent', get_defined_vars());
		
		if (!Authorizer::isCurrentUserAdministrator() && !$this->model->isPasswordCorrect($user['id'], $currentPassword))
		{
			$this->handleChangeUsernamePageGet($user, InputError::IncorrectPassword);
			return;
		}
		
		if (!Validation::isLatinAlphabetAndNumbers($newUsername))
		{
			$this->handleChangeUsernamePageGet($user, InputError::UsernameForbiddenSymbols);
			return;
		}
		
		if (mb_strlen($newUsername) < self::ACCOUNT_DATA_MIN_LENGTH)
		{
			$this->handleChangeUsernamePageGet($user, InputError::UsernameLengthIncorrect);
			return;
		}
		
		if (mb_strlen($newUsername) > self::ACCOUNT_DATA_MAX_LENGTH)
		{
			$this->handleChangeUsernamePageGet($user, InputError::UsernameLengthIncorrect);
			return;
		}
		
		if ($this->model->isUsernameRegistered($newUsername))
		{
			$this->handleChangeUsernamePageGet($user, InputError::UsernameTaken);
			return;
		}
		
		$this->model->updateUserData($user['id'], newUsername: $newUsername);
		
		if (!Authorizer::isCurrentUserAdministrator())
		{
			$user = $this->model->getUser(id: $user['id']);
			$this->createUserSession($user);
		}
		
		$this->handleRedirect(Http::buildPath($this->language, 'user', $user['uri']));
	}
	
	final public function handleChangePasswordPage(string $userUri): void
	{
		$user = $this->model->getUser(uri: $userUri);
		
		if (!Authorizer::isCurrentUser($user['id']) && !Authorizer::isCurrentUserAdministrator())
			throw HttpStatus::NotFound->exception();
		
		if (Authorizer::isCurrentUserViolator())
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleChangePasswordPageGet($user);
				break;
			
			case 'POST':
				$this->handleChangePasswordPagePost($user);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleChangePasswordPageGet(array $user, InputError $error = InputError::None): void
	{
		$_SESSION['change_password_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderChangePasswordPage($user, $error);
	}
	
	private function handleChangePasswordPagePost(array $user): void
	{	
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$newPassword     = $_POST['password']                         ?? null;
		$currentPassword = $_POST['current_password']                 ?? null;
		$userNonce       = $_POST['nonce']                            ?? null;
		$serverNonce     = $_SESSION['change_password_page']['nonce'] ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($newPassword, $currentPassword))
			throw HttpStatus::UnprocessableEntity->exception('User data was not sent', get_defined_vars());
		
		if (!Authorizer::isCurrentUserAdministrator() && !$this->model->isPasswordCorrect($user['id'], $currentPassword))
		{
			$this->handleChangePasswordPageGet($user, InputError::IncorrectPassword);
			return;
		}
		
		if (!Validation::isLatinAlphabetAndNumbers($newPassword))
		{
			$this->handleChangePasswordPageGet($user, InputError::PasswordForbiddenSymbols);
			return;
		}
		
		if (mb_strlen($newPassword) < self::ACCOUNT_DATA_MIN_LENGTH)
		{
			$this->handleChangePasswordPageGet($user, InputError::PasswordLengthIncorrect);
			return;
		}
		
		if (mb_strlen($newPassword) > self::ACCOUNT_DATA_MAX_LENGTH)
		{
			$this->handleChangePasswordPageGet($user, InputError::PasswordLengthIncorrect);
			return;
		}
		
		$this->model->updateUserData($user['id'], newPassword: $newPassword);
		
		if (!Authorizer::isCurrentUserAdministrator())
		{
			$user = $this->model->getUser(id: $user['id']);
			$this->createUserSession($user);
		}
		
		$this->handleRedirect(Http::buildPath($this->language, 'user', $user['uri']));
		
		unset($_SESSION['change_password_page']);
	}
	
	final public function handleChangeAboutMePage(string $userUri): void
	{
		$user = $this->model->getUser(uri: $userUri, fetchMinInfo: false);
		
		if (!Authorizer::isCurrentUser($user['id']) && !Authorizer::isCurrentUserAdministrator())
			throw HttpStatus::NotFound->exception();
		
		if (Authorizer::isCurrentUserViolator())
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleChangeAboutMePageGet($user);
				break;
			
			case 'POST':
				$this->handleChangeAboutMePagePost($user);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleChangeAboutMePageGet(array $user, InputError $error = InputError::None): void
	{
		$_SESSION['change_about_me_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderChangeAboutMePage($user, $error);
	}
	
	private function handleChangeAboutMePagePost(array $user): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$newAboutMe  = $_POST['about_me']                         ?? null;
		$userNonce   = $_POST['nonce']                            ?? null;
		$serverNonce = $_SESSION['change_about_me_page']['nonce'] ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if ($newAboutMe === null)
			throw HttpStatus::UnprocessableEntity->exception('User data was not sent', get_defined_vars());
		
		$this->model->updateUserData($user['id'], newAboutMe: $newAboutMe);
		
		if (!Authorizer::isCurrentUserAdministrator())
		{
			$user = $this->model->getUser(id: $user['id']);
			$this->createUserSession($user);
		}
		
		$this->handleRedirect(Http::buildPath($this->language, 'user', $user['uri']));
	}
	
	final public function handleDeleteAccountPage(string $userUri): void
	{
		$user = $this->model->getUser(username: $userUri);
		
		if (!$user)
			throw HttpStatus::NotFound->exception();
		
		if (!Authorizer::isCurrentUser($user['id']) && !Authorizer::isCurrentUserAdministrator())
			throw HttpStatus::NotFound->exception();
		
		if (Authorizer::isCurrentUserViolator())
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleDeleteAccountPageGet($user);
				break;
			
			case 'POST':
				$this->handleDeleteAccountPagePost($user);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleDeleteAccountPageGet(array $user, InputError $error = InputError::None): void
	{
		$_SESSION['delete_account_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderDeleteAccountPage($user, $error);
	}
	
	private function handleDeleteAccountPagePost(array $user): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$password    = $_POST['password']                        ?? null;
		$userNonce   = $_POST['nonce']                           ?? null;
		$serverNonce = $_SESSION['delete_account_page']['nonce'] ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (!$password)
			throw HttpStatus::UnprocessableEntity->exception('User data was not sent', get_defined_vars());
		
		if (!$this->model->isPasswordCorrect($user['id'], $password))
		{
			$this->handleDeleteAccountPageGet($user, InputError::IncorrectPassword);
			return;
		}
		
		unset($_SESSION['delete_account_page']);
		
		$this->model->deleteUser($user);
		$this->handleLogOutPage();
	}
}
