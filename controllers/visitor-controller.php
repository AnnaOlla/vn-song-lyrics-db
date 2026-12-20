<?php

class VisitorController extends ErrorController
{
	protected const ACCOUNT_DATA_MIN_LENGTH = 4;
	protected const ACCOUNT_DATA_MAX_LENGTH = 32;
	
	private   const RESULTS_LIMIT_MAX_VALUE = 30;
	
	public function __construct(string $language)
	{
		parent::__construct($language);
		
		$this->model = new VisitorModel($language);
		$this->view = new VisitorView($language);
	}
	
	//------------------------//
	//      Log-In Pages      //
	//------------------------//
	
	final protected function createUserSession(array $userData): void
	{
		session_regenerate_id();
		
		$_SESSION['user'] = 
		[
			'id'        => $userData['id'],
			'username'  => $userData['username'],
			'uri'       => $userData['uri'],
			'role'      => $userData['role_technical_name'],
			'role_id'   => $userData['role_id'],
			'user_role' =>
			[
				'ru' => $userData['language_name_ru'],
				'en' => $userData['language_name_en'],
				'ja' => $userData['language_name_ja']
			]
		];
	}
	
	final public function handleLogInPage(): void
	{
		if (!Authorizer::isCurrentUserVisitor())
		{
			$redirect = $_SERVER['HTTP_REFERER'] ?? Http::buildPath($this->language);
		
			$this->handleRedirect($redirect);
			return;
		}
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleLogInPageGet();
				break;
			
			case 'POST':
				$this->handleLogInPagePost();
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
	
	private function handleLogInPageGet
	(
		string|null $email = null,
		InputError  $error = InputError::None
	): void
	{
		if (isset($_SERVER['HTTP_REFERER']))
			$_SESSION['log_in_page']['redirect'] = $_SERVER['HTTP_REFERER'];
		else
			$_SESSION['log_in_page']['redirect'] = Http::buildPath($this->language);
		
		$_SESSION['log_in_page']['nonce'] = Cryptography::generateNonce();
		
		$this->view->renderLogInPage($email, $error);
	}
	
	private function handleLogInPagePost(): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$email       = $_POST['email']                   ?? null;
		$password    = $_POST['password']                ?? null;
		$ipAddress   = $_SERVER['REMOTE_ADDR']           ?? null;
		$userNonce   = $_POST['nonce']                   ?? null;
		$serverNonce = $_SESSION['log_in_page']['nonce'] ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($email, $password, $ipAddress))
			throw HttpStatus::BadRequest->exception('Log-in data was not sent', get_defined_vars());
		
		if (!$this->model->isEmailRegistered($email))
		{
			$this->handleLogInPageGet($email, InputError::EmailNotFound);
			return;
		}
		
		$userId = $this->model->getUserIdWithEmail($email);
		
		if (!$this->model->isPasswordCorrect($userId, $password))
		{
			$this->handleLogInPageGet($email, InputError::IncorrectPassword);
			return;
		}
		
		$userData = $this->model->getUserData(id: $userId);
		$this->createUserSession($userData);
		
		$this->model->updateLastLogInTimestamp($userId);
		$this->model->addUserFingerprint($userId, $ipAddress);
		
		$this->handleRedirect($_SESSION['log_in_page']['redirect']);
		
		unset($_SESSION['log_in_page']);
	}
	
	final public function handleSignUpPage(): void
	{
		if (!Authorizer::isCurrentUserVisitor())
		{
			$redirect = $_SERVER['HTTP_REFERER'] ?? Http::buildPath($this->language);
		
			$this->handleRedirect($redirect);
			return;
		}
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleSignUpPageGet();
				break;
			
			case 'POST':
				$this->handleSignUpPagePost();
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
	
	private function handleSignUpPageGet
	(
		string|null $username = null,
		string|null $email    = null,
		InputError  $error    = InputError::None
	): void
	{
		if (isset($_SERVER['HTTP_REFERER']))
			$_SESSION['sign_up_page']['redirect'] = $_SERVER['HTTP_REFERER'];
		else
			$_SESSION['sign_up_page']['redirect'] = Http::buildPath($this->language);
		
		$_SESSION['sign_up_page']['nonce'] = Cryptography::generateNonce();
		
		[
			'solution'     => $_SESSION['sign_up_page']['captcha'],
			'base64_image' => $captchaBase64Image
		] = $this->model->getRandomCaptcha(6, 3);
		
		$this->view->renderSignUpPage($username, $email, $error, $captchaBase64Image);
	}
	
	private function handleSignUpPagePost(): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$username      = $_POST['username']                   ?? null;
		$email         = $_POST['email']                      ?? null;
		$password      = $_POST['password']                   ?? null;
		$ipAddress     = $_SERVER['REMOTE_ADDR']              ?? null;
		$userCaptcha   = $_POST['captcha']                    ?? null;
		$serverCaptcha = $_SESSION['sign_up_page']['captcha'] ?? null;
		$userNonce     = $_POST['nonce']                      ?? null;
		$serverNonce   = $_SESSION['sign_up_page']['nonce']   ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($username, $email, $password, $ipAddress))
			throw HttpStatus::BadRequest->exception('Sign-up data was not sent', get_defined_vars());
		
		if (!Validation::areCaptchasEqual($serverCaptcha, $userCaptcha))
		{
			$this->handleSignUpPageGet($username, $email, InputError::CaptchaInvalid);
			return;
		}
		
		if (!Validation::isLatinAlphabetAndNumbers($username))
		{
			$this->handleSignUpPageGet($username, $email, InputError::UsernameForbiddenSymbols);
			return;
		}
		
		if (mb_strlen($username) < self::ACCOUNT_DATA_MIN_LENGTH)
		{
			$this->handleSignUpPageGet($username, $email, InputError::UsernameLengthIncorrect);
			return;
		}
		
		if (mb_strlen($username) > self::ACCOUNT_DATA_MAX_LENGTH)
		{
			$this->handleSignUpPageGet($username, $email, InputError::UsernameLengthIncorrect);
			return;
		}
		
		if ($this->model->isUsernameRegistered($username))
		{
			$this->handleSignUpPageGet($username, $email, InputError::UsernameTaken);
			return;
		}
		
		if (!Validation::isEmailValid($email))
		{
			$this->handleSignUpPageGet($username, $email, InputError::EmailInvalid);
			return;
		}
		
		if ($this->model->isEmailRegistered($email))
		{
			$this->handleSignUpPageGet($username, $email, InputError::EmailTaken);
			return;
		}
		
		if (!Validation::isLatinAlphabetAndNumbers($password))
		{
			$this->handleSignUpPageGet($username, $email, InputError::PasswordForbiddenSymbols);
			return;
		}
		
		if (mb_strlen($password) < self::ACCOUNT_DATA_MIN_LENGTH)
		{
			$this->handleSignUpPageGet($username, $email, InputError::PasswordLengthIncorrect);
			return;
		}
		
		if (mb_strlen($password) > self::ACCOUNT_DATA_MAX_LENGTH)
		{
			$this->handleSignUpPageGet($username, $email, InputError::PasswordLengthIncorrect);
			return;
		}
		
		$userId   = $this->model->createUser($username, $password, $email);
		$userData = $this->model->getUserData(id: $userId);
		
		$this->createUserSession($userData);
		$this->model->addUserFingerprint($userId, $ipAddress);
		
		$this->handleRedirect($_SESSION['sign_up_page']['redirect']);
		
		unset($_SESSION['sign_up_page']);
	}
	
	final public function handleLogOutPage(): void
	{
		if (!Authorizer::isCurrentUserVisitor())
			Authorizer::endSession();
		
		$redirect = $_SERVER['HTTP_REFERER'] ?? Http::buildPath($this->language);
		
		$this->handleRedirect($redirect);
	}
	
	//---------------------------------//
	//      Pages to view content      //
	//---------------------------------//
	
	final public function handleHomePage(): void
	{
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleHomePageGet();
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleHomePageGet(): void
	{
		$count = 3;
		
		$games         = $this->model->getLastAddedGames($count);
		$albums        = $this->model->getLastAddedAlbums($count);
		$artists       = $this->model->getLastAddedArtists($count);
		$characters    = $this->model->getLastAddedCharacters($count);
		$lyrics        = $this->model->getLastAddedLyrics($count);
		$translations  = $this->model->getLastAddedTranslations($count, false);
		
		$this->view->renderHomePage($games, $albums, $artists, $characters, $lyrics, $translations);
	}
	
	final public function handleGameListPage(): void
	{
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleGameListPageGet();
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleGameListPageGet(): void
	{
		if (!Validation::isDataEncodedInUtf8($_GET))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$limit  = $_GET['limit']  ?? null;
		$page   = $_GET['page']   ?? null;
		$search = $_GET['search'] ?? null;
		
		$limit  = Parsing::parseNullableInteger($limit, 1, self::RESULTS_LIMIT_MAX_VALUE);
		$page   = Parsing::parseNullableInteger($page, 1);
		$search = Parsing::trimNullableString($search);
		
		if ($limit === null || $page === null)
			throw HttpStatus::BadRequest->exception('Limit or page were not set', get_defined_vars());
		
		$list  = $this->model->getGameList(page: $page, limit: $limit, search: $search);
		$count = $this->model->getGameCount(search: $search);
		
		$this->view->renderGameListPage($list, $count, $page, $limit, $search);
	}
	
	final public function handleAlbumListPage(): void
	{
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleAlbumListPageGet();
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleAlbumListPageGet(): void
	{
		if (!Validation::isDataEncodedInUtf8($_GET))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$limit  = $_GET['limit']  ?? null;
		$page   = $_GET['page']   ?? null;
		$search = $_GET['search'] ?? null;
		
		$limit  = Parsing::parseNullableInteger($limit, 1, self::RESULTS_LIMIT_MAX_VALUE);
		$page   = Parsing::parseNullableInteger($page, 1);
		$search = Parsing::trimNullableString($search);
		
		if ($limit === null || $page === null)
			throw HttpStatus::BadRequest->exception('Limit or page were not set', get_defined_vars());
		
		$list  = $this->model->getAlbumList(page: $page, limit: $limit, search: $search);
		$count = $this->model->getAlbumCount(search: $search);
		
		$this->view->renderAlbumListPage($list, $count, $page, $limit, $search);
	}
	
	final public function handleArtistListPage(): void
	{
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleArtistListPageGet();
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleArtistListPageGet(): void
	{
		if (!Validation::isDataEncodedInUtf8($_GET))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$limit  = $_GET['limit']  ?? null;
		$page   = $_GET['page']   ?? null;
		$search = $_GET['search'] ?? null;
		
		$limit  = Parsing::parseNullableInteger($limit, 1, self::RESULTS_LIMIT_MAX_VALUE);
		$page   = Parsing::parseNullableInteger($page, 1);
		$search = Parsing::trimNullableString($search);
		
		if ($limit === null || $page === null)
			throw HttpStatus::BadRequest->exception('Limit or page were not set', get_defined_vars());
		
		$list  = $this->model->getArtistList(page: $page, limit: $limit, search: $search);
		$count = $this->model->getArtistCount(search: $search);
		
		$this->view->renderArtistListPage($list, $count, $page, $limit, $search);
	}
	
	final public function handleCharacterListPage(): void
	{
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleCharacterListPageGet();
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleCharacterListPageGet(): void
	{
		if (!Validation::isDataEncodedInUtf8($_GET))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$limit  = $_GET['limit']  ?? null;
		$page   = $_GET['page']   ?? null;
		$search = $_GET['search'] ?? null;
		
		$limit  = Parsing::parseNullableInteger($limit, 1, self::RESULTS_LIMIT_MAX_VALUE);
		$page   = Parsing::parseNullableInteger($page, 1);
		$search = Parsing::trimNullableString($search);
		
		if ($limit === null || $page === null)
			throw HttpStatus::BadRequest->exception('Limit or page were not set', get_defined_vars());
		
		$list  = $this->model->getCharacterList(page: $page, limit: $limit, search: $search);
		$count = $this->model->getCharacterCount(search: $search);
		
		$this->view->renderCharacterListPage($list, $count, $page, $limit, $search);
	}
	
	final public function handleSongListPage(): void
	{
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleSongListPageGet();
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleSongListPageGet(): void
	{
		if (!Validation::isDataEncodedInUtf8($_GET))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$limit  = $_GET['limit']  ?? null;
		$page   = $_GET['page']   ?? null;
		$search = $_GET['search'] ?? null;
		
		$limit  = Parsing::parseNullableInteger($limit, 1, self::RESULTS_LIMIT_MAX_VALUE);
		$page   = Parsing::parseNullableInteger($page, 1);
		$search = Parsing::trimNullableString($search);
		
		if ($limit === null || $page === null)
			throw HttpStatus::BadRequest->exception('Limit or page were not set', get_defined_vars());
		
		$list  = $this->model->getSongList(page: $page, limit: $limit, search: $search, hasVocal: true);
		$count = $this->model->getSongCount(search: $search, hasVocal: true);
		
		$this->view->renderSongListPage($list, $count, $page, $limit, $search);
	}
	
	final public function handleTranslationListPage(): void
	{
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleTranslationListPageGet();
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleTranslationListPageGet(): void
	{
		if (!Validation::isDataEncodedInUtf8($_GET))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$limit  = $_GET['limit']  ?? null;
		$page   = $_GET['page']   ?? null;
		$search = $_GET['search'] ?? null;
		
		$limit  = Parsing::parseNullableInteger($limit, 1, self::RESULTS_LIMIT_MAX_VALUE);
		$page   = Parsing::parseNullableInteger($page, 1);
		$search = Parsing::trimNullableString($search);
		
		if ($limit === null || $page === null)
			throw HttpStatus::BadRequest->exception('Limit or page were not set', get_defined_vars());
		
		$list  = $this->model->getTranslationList(page: $page, limit: $limit, search: $search);
		$count = $this->model->getTranslationCount(search: $search);
		
		$this->view->renderTranslationListPage($list, $count, $page, $limit, $search);
	}
	
	final public function handleGamePage(string $gameUri): void
	{
		$game = $this->model->getGame($gameUri);
		
		if (!$game)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewGame($game) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleGamePageGet($game);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleGamePageGet(array $game): void
	{
		$albumList     = $this->model->getAlbumList    (gameUri: $game['uri']);
		$characterList = $this->model->getCharacterList(gameUri: $game['uri']);
		
		$this->view->renderGamePage($game, $albumList, $characterList);
	}
	
	final public function handleAlbumPage(string $albumUri): void
	{
		$album = $this->model->getAlbum($albumUri);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleAlbumPageGet($album);
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleAlbumPageGet(array $album): void
	{
		$songList = $this->model->getSongList
		(
			albumUri: $album['uri'],
			orderBy: ['sn.disc_number ASC', 'sn.track_number ASC']
		);
		$gameList = $this->model->getGameList(albumUri: $album['uri']);
		
		$this->view->renderAlbumPage($album, $songList, $gameList);
	}
	
	final public function handleArtistPage(string $artistUri): void
	{
		$artist = $this->model->getArtist($artistUri);
		
		if (!$artist)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewArtist($artist) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleArtistPageGet($artist);
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleArtistPageGet(array $artist): void
	{
		$aliasList     = $this->model->getArtistList(aliasesOfId: $artist['id']);
		$characterList = $this->model->getCharacterList(artistUri: $artist['uri']);
		$songList      = $this->model->getSongList(artistUri: $artist['uri']);
		
		$this->view->renderArtistPage($artist, $aliasList, $characterList, $songList);
	}
	
	final public function handleCharacterPage(string $characterUri): void
	{
		$character = $this->model->getCharacter($characterUri);
		
		if (!$character)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewCharacter($character) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleCharacterPageGet($character);
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleCharacterPageGet(array $character): void
	{		
		$gameList   = $this->model->getGameList(characterUri: $character['uri']);
		$artistList = $this->model->getArtistList(characterUri: $character['uri']);
		$songList   = $this->model->getSongList(characterUri: $character['uri']);
		
		$this->view->renderCharacterPage($character, $gameList, $artistList, $songList);
	}
	
	final public function handleLyricsPage(string $albumUri, string $songUri): void
	{
		$album         = $this->model->getAlbum($albumUri);
		$song          = $this->model->getSong($albumUri, $songUri);
		$performerList = $this->model->getPerformerList(albumUri: $album['uri'], songUri: $song['uri']);
		$tagList       = $this->model->getSongTagList
		(
			fetchMinInfo: true,
			songId:       $song['id'],
			orderBy:      ['t.name_'.$this->language.' ASC']
		);
		
		if ($song['original_song_id'])
		{
			$originalSong    = $this->model->getSong(songId: $song['original_song_id']);
			$originalAlbum   = $this->model->getAlbum(albumUri: $originalSong['album_uri']);
			$translationList = $this->model->getTranslationList
			(
				albumUri: $originalAlbum['uri'],
				songUri:  $originalSong['uri'],
				orderBy:  ['lg.name_'.$this->language.' ASC', 'tr.id ASC']
			);
		}
		else
		{
			$originalSong    = null;
			$originalAlbum   = null;
			$translationList = $this->model->getTranslationList
			(
				albumUri: $album['uri'],
				songUri:  $song['uri'],
				orderBy:  ['lg.name_'.$this->language.' ASC', 'tr.id ASC']
			);
		}
		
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
		
		if ($originalAlbum && RoleManager::getStateToViewAlbum($originalAlbum) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if ($originalSong && RoleManager::getStateToViewSong($originalSong) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if ($originalSong && RoleManager::getStateToViewLyrics($originalSong) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (!$song['has_vocal'])
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleLyricsPageGet
				(
					$album,
					$song,
					$performerList,
					$originalAlbum,
					$originalSong,
					$translationList,
					$tagList
				);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleLyricsPageGet
	(
		array      $album,
		array      $song,
		array      $performerList,
		array|null $originalAlbum,
		array|null $originalSong,
		array      $translationList,
		array      $tagList
	): void
	{
		if (!$song['lyrics'] && !$originalSong || !$song['lyrics'] && $originalSong && !$originalSong['lyrics'])
			$this->view->renderNoLyricsPage($album, $song);
		else
			$this->view->renderLyricsPage($album, $song, $originalAlbum, $originalSong, $performerList, $translationList, $tagList);
	}
	
	final public function handleTranslationPage(string $albumUri, string $songUri, string $translationUri): void
	{
		$album         = $this->model->getAlbum($albumUri);
		$song          = $this->model->getSong($albumUri, $songUri);
		$performerList = $this->model->getPerformerList(albumUri: $albumUri, songUri: $songUri);
		$tagList       = $this->model->getSongTagList
		(
			fetchMinInfo: true,
			songId:       $song['id'],
			orderBy:      ['t.name_'.$this->language.' ASC']
		);
		
		if ($album && $song && $song['original_song_id'])
		{
			$originalSong  = $this->model->getSong(songId: $song['original_song_id']);
			$originalAlbum = $this->model->getAlbum(albumUri: $originalSong['album_uri']);
			$translation   = $this->model->getTranslation
			(
				$originalSong['album_uri'],
				$originalSong['uri'],
				$translationUri
			);
			$translationList = $this->model->getTranslationList
			(
				albumUri: $originalSong['album_uri'],
				songUri:  $originalSong['uri'],
				orderBy:  ['lg.name_'.$this->language.' ASC', 'tr.id ASC']
			);
		}
		else
		{
			$originalSong  = null;
			$originalAlbum = null;
			$translation   = $this->model->getTranslation
			(
				$albumUri,
				$songUri,
				$translationUri
			);
			$translationList = $this->model->getTranslationList
			(
				albumUri: $albumUri,
				songUri:  $songUri,
				orderBy:  ['lg.name_'.$this->language.' ASC', 'tr.id ASC']
			);
		}
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (!$song)
			throw HttpStatus::NotFound->exception();
		
		if ($song['original_song_id'] && !$originalSong)
			throw HttpStatus::NotFound->exception();
		
		if (!$translation)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewSong($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewLyrics($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if ($originalAlbum && RoleManager::getStateToViewAlbum($originalAlbum) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if ($originalSong && RoleManager::getStateToViewSong($originalSong) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if ($originalSong && RoleManager::getStateToViewLyrics($originalSong) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToViewTranslation($translation) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleTranslationPageGet
				(
					$album,
					$song,
					$originalAlbum,
					$originalSong,
					$translation,
					$performerList,
					$translationList,
					$tagList
				);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleTranslationPageGet
	(
		array      $album,
		array      $song,
		array|null $originalAlbum,
		array|null $originalSong,
		array      $translation,
		array      $performerList,
		array      $translationList,
		array      $tagList
	): void
	{
		$this->view->renderTranslationPage
		(
			$album,
			$song,
			$originalAlbum,
			$originalSong,
			$translation,
			$performerList,
			$translationList,
			$tagList
		);
	}
	
	final public function handleSongTagListPage(): void
	{
		$tagList = $this->model->getSongTagList
		(
			fetchMinInfo: false,
			orderBy:      ['name_'.$this->language.' ASC']
		);
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleSongTagListPageGet($tagList);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleSongTagListPageGet(array $tagList): void
	{
		$this->view->renderSongTagListPage($tagList);
	}
	
	final public function handleFeedbackPage(): void
	{
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleFeedbackPageGet();
				break;
			
			case 'POST':
				$this->handleFeedbackPagePost();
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
	
	private function handleFeedbackPageGet
	(
		string|null $feedback = null,
		InputError  $error   = InputError::None
	): void
	{
		[
			'solution'     => $_SESSION['feedback_page']['captcha'],
			'base64_image' => $captchaBase64Image
		] = $this->model->getRandomCaptcha(4, 0);
		
		$_SESSION['feedback_page']['nonce'] = Cryptography::generateNonce();
		
		$feedbacks = $this->model->getFeedbackList();
		$this->view->renderFeedbackPage($feedbacks, $feedback, $error, $captchaBase64Image);
	}
	
	private function handleFeedbackPagePost(): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$senderId      = $_SESSION['user']['id']               ?? null;
		$senderIp      = $_SERVER['REMOTE_ADDR']               ?? null;
		$message       = $_POST['message']                     ?? null;
		$userCaptcha   = $_POST['captcha']                     ?? null;
		$serverCaptcha = $_SESSION['feedback_page']['captcha'] ?? null;
		$userNonce     = $_POST['nonce']                       ?? null;
		$serverNonce   = $_SESSION['feedback_page']['nonce']   ?? null;
		
		$message       = Parsing::trimNullableString($message);
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::isNullOrEmpty($senderIp, $message))
			throw HttpStatus::UnprocessableEntity->exception('Feedback data was not sent');
		
		if (!Validation::areCaptchasEqual($serverCaptcha, $userCaptcha))
		{
			$this->handleFeedbackPageGet($message, InputError::CaptchaInvalid);
			return;
		}
		
		$this->model->addFeedback($senderId, $senderIp, $message);
		$this->handleRedirect(Http::buildPath($this->language, 'feedback'));
		
		unset($_SESSION['feedback_page']);
	}
	
	private function handleReportPost(): void
	{
		if (!Validation::isDataEncodedInUtf8($_POST))
			throw HttpStatus::BadRequest->exception('Data was sent in incorrect encoding', get_defined_vars());
		
		$senderId    = $_SESSION['user']['id']           ?? null;
		$ipAddress   = $_SERVER['REMOTE_ADDR']           ?? null;
		$message     = $_POST['report_text']             ?? null;
		$entityUri   = $_POST['entity_uri']              ?? null;
		$userAgent   = $_SERVER['HTTP_USER_AGENT']       ?? null;
		
		$userNonce   = $_POST['nonce']                   ?? null;
		$serverNonce = $_SESSION['report_page']['nonce'] ?? null;
		
		if (!Validation::areNoncesEqual($serverNonce, $userNonce))
			throw HttpStatus::BadRequest->exception('Nonce was incorrect', get_defined_vars());
		
		if (Validation::haveNullOrEmpty($ipAddress, $message, $entityUri, $userAgent))
			throw HttpStatus::UnprocessableEntity->exception('Null or empty submitted', get_defined_vars());
		
		$this->model->addReport
		(
			$senderId,
			$ipAddress,
			$message,
			$entityUri,
			$userAgent
		);
		
		$this->handleRedirect($entityUri);
		
		unset($_SESSION['report_page']);
	}
	
	final public function handleReportGamePage(string $gameUri): void
	{
		$game = $this->model->getGame($gameUri);
		
		if (!$game)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewGame($game) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToReportGame($game) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleReportGamePageGet($game);
				break;
			
			case 'POST':
				$this->handleReportPost();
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
	
	final public function handleReportGamePageGet(array $game): void
	{
		$_SESSION['report_page']['nonce'] = Cryptography::generateNonce();
		
		$linkBack = Http::buildPath($this->language, 'game', $game['uri']);
		$this->view->renderReportPage('game', $game['transliterated_name'], $linkBack);
	}
	
	final public function handleReportAlbumPage(string $albumUri): void
	{
		$album = $this->model->getAlbum($albumUri);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToReportAlbum($album) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleReportAlbumPageGet($album);
				break;
			
			case 'POST':
				$this->handleReportPost();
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
	
	private function handleReportAlbumPageGet(array $album): void
	{
		$_SESSION['report_page']['nonce'] = Cryptography::generateNonce();
		
		$linkBack = Http::buildPath($this->language, 'album', $album['uri']);
		$this->view->renderReportPage('album', $album['transliterated_name'], $linkBack);
	}
	
	final public function handleReportArtistPage(string $artistUri): void
	{
		$artist = $this->model->getArtist($artistUri);
		
		if (!$artist)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewArtist($artist) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToReportArtist($artist) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleReportArtistPageGet($artist);
				break;
			
			case 'POST':
				$this->handleReportPost();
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
	
	private function handleReportArtistPageGet(array $artist): void
	{
		$_SESSION['report_page']['nonce'] = Cryptography::generateNonce();
		
		$linkBack = Http::buildPath($this->language, 'artist', $artist['uri']);
		$this->view->renderReportPage('artist', $artist['transliterated_name'], $linkBack);
	}
	
	final public function handleReportCharacterPage(string $characterUri): void
	{
		$character = $this->model->getCharacter($characterUri);
		
		if (!$character)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewCharacter($character) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToReportCharacter($character) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleReportCharacterPageGet($character);
				break;
			
			case 'POST':
				$this->handleReportPost();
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
	
	private function handleReportCharacterPageGet(array $character): void
	{
		$_SESSION['report_page']['nonce'] = Cryptography::generateNonce();
		
		$linkBack = Http::buildPath($this->language, 'character', $character['uri']);
		$this->view->renderReportPage('character', $character['transliterated_name'], $linkBack);
	}
	
	final public function handleReportLyricsPage(string $albumUri, string $songUri): void
	{
		$album = $this->model->getAlbum($albumUri);
		$song  = $this->model->getSong($albumUri, $songUri);
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (!$song)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToReportAlbum($album) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		if (RoleManager::getStateToViewSong($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToReportSong($song) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		if (RoleManager::getStateToViewLyrics($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToReportLyrics($song) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleReportLyricsPageGet($album, $song);
				break;
			
			case 'POST':
				$this->handleReportPost();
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
	
	private function handleReportLyricsPageGet(array $album, array $song): void
	{
		$_SESSION['report_page']['nonce'] = Cryptography::generateNonce();
		
		$linkBack = Http::buildPath($this->language, 'album', $album['uri'], 'song', $song['uri']);
		$this->view->renderReportPage('lyrics', $song['transliterated_name'], $linkBack);
	}
	
	final public function handleReportTranslationPage(string $albumUri, string $songUri, string $translationUri): void
	{
		$album = $this->model->getAlbum($albumUri);
		$song  = $this->model->getSong($albumUri, $songUri);
		
		if ($album && $song && $song['original_song_id'])
		{
			$originalSong = $this->model->getSong(songId: $song['original_song_id']);
			$translation  = $this->model->getTranslation
			(
				$originalSong['album_uri'],
				$originalSong['uri'],
				$translationUri
			);
		}
		else
		{
			$originalSong = null;
			$translation  = $this->model->getTranslation
			(
				$albumUri,
				$songUri,
				$translationUri
			);
		}
		
		if (!$album)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewAlbum($album) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToReportAlbum($album) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		if (!$song)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewSong($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToReportSong($song) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		if (RoleManager::getStateToViewLyrics($song) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToReportLyrics($song) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		if (!$translation)
			throw HttpStatus::NotFound->exception();
		
		if (RoleManager::getStateToViewTranslation($translation) !== AccessState::Ok)
			throw HttpStatus::UnavailableForLegalReasons->exception();
		
		if (RoleManager::getStateToReportTranslation($translation) !== AccessState::Ok)
			throw HttpStatus::Forbidden->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleReportTranslationPageGet($album, $song, $translation);
				break;
			
			case 'POST':
				$this->handleReportPost();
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
	
	private function handleReportTranslationPageGet(array $album, array $song, array $translation): void
	{
		$_SESSION['report_page']['nonce'] = Cryptography::generateNonce();
		
		$linkBack = Http::buildPath($this->language, 'album', $album['uri'], 'song', $song['uri'], 'translation', $translation['uri']);
		$this->view->renderReportPage('translation', $translation['name'], $linkBack);
	}
	
	//-----------------------------------//
	//      Pages to modify content      //
	//-----------------------------------//
	
	public function handleAddGamePage(): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleAddAlbumPage(): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleAddArtistPage(): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleAddCharacterPage(): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleAddSongPage(string $albumUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleAddLyricsPage(string $albumUri, string $songUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleAddTranslationPage(string $albumUri, string $songUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleEditGamePage(string $gameUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleEditAlbumPage(string $albumUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleEditArtistPage(string $artistUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleEditCharacterPage(string $characterUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleEditSongPage(string $albumUri, string $songUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleEditLyricsPage(string $albumUri, string $songUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleEditTranslationPage(string $albumUri, string $songUri, string $translationUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleDeleteGamePage(string $gameUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleDeleteAlbumPage(string $albumUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleDeleteArtistPage(string $artistUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleDeleteCharacterPage(string $characterUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleDeleteSongPage(string $albumUri, string $songUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleDeleteLyricsPage(string $albumUri, string $songUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	public function handleDeleteTranslationPage(string $albumUri, string $songUri, string $translationUri): void
	{
		throw HttpStatus::Unauthorized->exception();
	}
	
	final public function handleUserPage(string $userUri): void
	{
		$user = $this->model->getUserData(uri: $userUri, fetchMinInfo: false);
		
		if (!$user)
			throw HttpStatus::NotFound->exception();
		
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->handleUserPageGet($user);
				break;
			
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	private function handleUserPageGet(array $user): void
	{
		$gameCount        = $this->model->getGameCount(userAddedUri: $user['username']);
		$albumCount       = $this->model->getAlbumCount(userAddedUri: $user['username']);
		$artistCount      = $this->model->getArtistCount(userAddedUri: $user['username']);
		$characterCount   = $this->model->getCharacterCount(userAddedUri: $user['username']);
		$songCount        = $this->model->getSongCount(userAddedUri: $user['username'], hasVocal: true, isOriginal: true);
		$translationCount = $this->model->getTranslationCount(userAddedUri: $user['username']);
		
		$this->view->renderUserPage
		(
			$user,
			$gameCount,
			$albumCount,
			$artistCount,
			$characterCount,
			$songCount,
			$translationCount
		);
	}
	
	final public function handleAboutPage(): void
	{
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->view->renderAboutPage();
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	final public function handlePolicyPage(): void
	{
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->view->renderPolicyPage();
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	final public function handleRulesPage(): void
	{
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->view->renderRulesPage();
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	final public function handleWritingGuidePage(): void
	{
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->view->renderWritingGuidePage();
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	final public function handleLyricsExamplePage(): void
	{
		switch ($_SERVER['REQUEST_METHOD'])
		{
			case 'GET':
				$this->view->renderLyricsExamplePage();
				break;
				
			case 'CONNECT':
			case 'DELETE':
			case 'HEAD':
			case 'OPTIONS':
			case 'PATCH':
			case 'POST':
			case 'PUT':
			case 'TRACE':
				throw HttpStatus::MethodNotAllowed->exception();
			
			default:
				throw HttpStatus::NotImplemented->exception();
		}
	}
	
	final public function handleFakeAdminPage(): void
	{
		throw HttpStatus::PaymentRequired->exception();
	}
	
	final public function handleBotTrapPage(): void
	{
		Authorizer::blockCurrentIp();
		throw HttpStatus::PermanentlyBlocked->exception();
	}
}
