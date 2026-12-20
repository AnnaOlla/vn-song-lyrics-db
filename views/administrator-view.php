<?php

class AdministratorView extends ContributorView
{
	public function __construct(string $language)
	{
		parent::__construct($language);
	}
	
	final public function renderControlPanelPage(): void
	{
		if (Authorizer::isMaintenanceModeActive())
			$maintenance = __('administrator.control_panel.maintenance.switch_off');
		else
			$maintenance = __('administrator.control_panel.maintenance.switch_on');
		
		$html[] = $this->startRender(title: 'Control Panel');
		
		$html[] = 
		'
		<article>
			<section>
				<h1>'.__('administrator.control_panel.heading').'</h1>
				
				<h2>'.__('administrator.control_panel.maintenance.heading').'</h2>
				<p><a href="/en/control-panel/switch-maintenance-mode">'.$maintenance.'</a></p>
				<br>
				
				<h2>'.__('administrator.control_panel.add.heading').'</h2>
				<p><a href="/en/control-panel/add-language">'.__('administrator.control_panel.add.language').'</a></p>
				<p><a href="/en/control-panel/add-tag">'.__('administrator.control_panel.add.tag').'</a></p>
				<br>
				
				<h2>'.__('administrator.control_panel.view.heading').'</h2>
				<p><a href="/en/control-panel/report-list">'.__('administrator.control_panel.view.report_list').'</a></p>
				<p><a href="/en/control-panel/user-list">'.__('administrator.control_panel.view.user_list').'</a></p>
				<br>
				
				<h2>'.__('administrator.control_panel.check.heading').'</h2>
				<p><a href="/en/control-panel/unchecked-game-list">'.__('administrator.control_panel.check.game_list').'</a></p>
				<p><a href="/en/control-panel/unchecked-album-list">'.__('administrator.control_panel.check.album_list').'</a></p>
				<p><a href="/en/control-panel/unchecked-artist-list">'.__('administrator.control_panel.check.artist_list').'</a></p>
				<p><a href="/en/control-panel/unchecked-character-list">'.__('administrator.control_panel.check.character_list').'</a></p>
				<p><a href="/en/control-panel/unchecked-song-list">'.__('administrator.control_panel.check.song_list').'</a></p>
				<p><a href="/en/control-panel/unchecked-translation-list">'.__('administrator.control_panel.check.translation_list').'</a></p>
				<br>
				
				<h2>'.__('administrator.control_panel.update_sitemap.heading').'</h2>
				<p><a href="/en/control-panel/update-static-pages-sitemap">'.__('administrator.control_panel.update_sitemap.static_list').'</a></p>
				<p><a href="/en/control-panel/update-game-list-sitemap">'.__('administrator.control_panel.update_sitemap.game_list').'</a></p>
				<p><a href="/en/control-panel/update-album-list-sitemap">'.__('administrator.control_panel.update_sitemap.album_list').'</a></p>
				<p><a href="/en/control-panel/update-artist-list-sitemap">'.__('administrator.control_panel.update_sitemap.artist_list').'</a></p>
				<p><a href="/en/control-panel/update-character-list-sitemap">'.__('administrator.control_panel.update_sitemap.character_list').'</a></p>
				<p><a href="/en/control-panel/update-song-list-sitemap">'.__('administrator.control_panel.update_sitemap.song_list').'</a></p>
				<p><a href="/en/control-panel/update-translation-list-sitemap">'.__('administrator.control_panel.update_sitemap.translation_list').'</a></p>
			</section>
		</article>
		';
		
		$html[] = $this->endRender();
		
		$this->echoHtml($html);
	}
	
	private function renderLanguageEditor(array|null $language, string $heading): void
	{
		if ($language)
		{
			$ownName = $language['own_name'];
			$ruName  = $language['name_ru'];
			$enName  = $language['name_en'];
			$jaName  = $language['name_ja'];
		}
		else
		{
			$ownName = null;
			$ruName  = null;
			$enName  = null;
			$jaName  = null;
		}
		
		$defaultReturnLink = Http::buildPath($this->language, 'control-panel');
		
		$html[] = $this->startRender
		(
			title:        $heading,
			cssSheetUris: ['/css/editor-page.css']
		);
		
		$html[] = 
		'
		<article>
			<section>
				'.$this->createHeading($heading, 1).'
				<form method="POST" enctype="multipart/form-data" autocomplete="off">
					<section>
						'.$this->createHeadingForInput(__('administrator.editor.language.name_own'), 2, true).'
						'.$this->createTextInput(['name' => 'own_name', 'value' => $ownName, 'required' => true]).'
					</section>
					<section>
						'.$this->createHeadingForInput(__('administrator.editor.language.name_ru'), 2, true).'
						'.$this->createTextInput(['name' => 'name_ru', 'value' => $ruName, 'required' => true]).'
					</section>
					<section>
						'.$this->createHeadingForInput(__('administrator.editor.language.name_en'), 2, true).'
						'.$this->createTextInput(['name' => 'name_en', 'value' => $enName, 'required' => true]).'
					</section>
					<section>
						'.$this->createHeadingForInput(__('administrator.editor.language.name_ja'), 2, true).'
						'.$this->createTextInput(['name' => 'name_ja', 'value' => $jaName, 'required' => true]).'
					</section>
					<section>
						<section class="page-controls">
							'.$this->createReturnButton($defaultReturnLink, __('base.controls.button.return')).'
							'.$this->createFillerSection().'
							'.$this->createSubmitButton(__('base.controls.button.submit')).'
						</section>
					</section>
				</form>
			</section>
			<section>
			</section>
		</article>
		';
		
		$html[] = $this->endRender();
		
		$this->echoHtml($html);
	}
	
	private function renderTagEditor(array|null $tag, string $heading): void
	{
		if ($tag)
		{
			$nameRu        = $tag['name_ru'];
			$nameEn        = $tag['name_en'];
			$nameJa        = $tag['name_ja'];
			$descriptionRu = $tag['description_ru'];
			$descriptionEn = $tag['description_en'];
			$descriptionJa = $tag['description_ja'];
			$tableName     =
			[
				'to_show' => mb_ucfirst($tag['table_name']),
				'to_send' => $tag['table_name']
			];
		}
		else
		{
			$nameRu        = null;
			$nameEn        = null;
			$nameJa        = null;
			$descriptionRu = null;
			$descriptionEn = null;
			$descriptionJa = null;
			$tableName     = null;
		}
		
		$tableNames =
		[
			['to_show' => 'Games',        'to_send' => 'games'],
			['to_show' => 'Albums',       'to_send' => 'albums'],
			['to_show' => 'Artists',      'to_send' => 'artists'],
			['to_show' => 'Characters',   'to_send' => 'characters'],
			['to_show' => 'Songs',        'to_send' => 'songs'],
			['to_show' => 'Translations', 'to_send' => 'translations']
		];
		
		$defaultReturnLink = Http::buildPath($this->language, 'control-panel');
		
		$html[] = $this->startRender
		(
			title:        $heading,
			cssSheetUris: ['/css/editor-page.css']
		);
		
		$html[] = 
		'
		<article>
			<section>
				'.$this->createHeading($heading, 1).'
				<form method="POST" enctype="multipart/form-data" autocomplete="off">
					<section>
						'.$this->createHeadingForInput(__('administrator.editor.tag.name_ru'), 2, true).'
						'.$this->createTextInput(['name' => 'name_ru', 'value' => $nameRu, 'required' => true]).'
					</section>
					<section>
						'.$this->createHeadingForInput(__('administrator.editor.tag.name_en'), 2, true).'
						'.$this->createTextInput(['name' => 'name_en', 'value' => $nameEn, 'required' => true]).'
					</section>
					<section>
						'.$this->createHeadingForInput(__('administrator.editor.tag.name_ja'), 2, true).'
						'.$this->createTextInput(['name' => 'name_ja', 'value' => $nameJa, 'required' => true]).'
					</section>
					<section>
						'.$this->createHeadingForInput(__('administrator.editor.tag.description_ru'), 2, true).'
						'.$this->createTextarea($descriptionRu, ['name' => 'description_ru', 'required' => true]).'
					</section>
					<section>
						'.$this->createHeadingForInput(__('administrator.editor.tag.description_en'), 2, true).'
						'.$this->createTextarea($descriptionEn, ['name' => 'description_en', 'required' => true]).'
					</section>
					<section>
						'.$this->createHeadingForInput(__('administrator.editor.tag.description_ja'), 2, true).'
						'.$this->createTextarea($descriptionJa, ['name' => 'description_ja', 'required' => true]).'
					</section>
					<section>
						'.$this->createHeadingForInput(__('administrator.editor.tag.table_name'), 2, true).'
						'.$this->createCustomSelect
						(
							iteratedOptions:         $tableNames,
							selectedOption:          $tableName,
							addEmptyOption:          true,
							keyToShownValue:         'to_show',
							keyToSentValue:          'to_send',
							attributesForSentInput:  ['name' => 'table_name', 'required' => true],
							attributesForShownInput:
							[
								'placeholder'             => __('base.controls.select.hint_idle'),
								'data-placeholder-select' => __('base.controls.select.hint_idle'),
								'data-placeholder-filter' => __('base.controls.select.hint_filter')
							]
						).'
					</section>
					<section>
						<section class="page-controls">
							'.$this->createReturnButton($defaultReturnLink, __('base.controls.button.return')).'
							'.$this->createFillerSection().'
							'.$this->createSubmitButton(__('base.controls.button.submit')).'
						</section>
					</section>
				</form>
			</section>
			<section>
			</section>
		</article>
		';
		
		$html[] = $this->endRender();
		
		$this->echoHtml($html);
	}
	
	final public function renderAddLanguagePage(): void
	{
		$this->renderLanguageEditor(null, __('administrator.editor.language.heading.add'));
	}
	
	final public function renderEditLanguagePage(array $language): void
	{
		$this->renderLanguageEditor($language, __('administrator.editor.language.heading.edit'));
	}
	
	final public function renderAddTagPage(): void
	{
		$this->renderTagEditor(null, __('administrator.editor.tag.heading.add'));
	}
	
	final public function renderEditTagPage(array $tag): void
	{
		$this->renderTagEditor($tag, __('administrator.editor.tag.heading.edit'));
	}
	
	final public function renderReportListPage(array $reports): void
	{
		$defaultReturnLink = Http::buildPath($this->language, 'control-panel');
		
		$html[] = $this->startRender
		(
			title: __('administrator.report_list.heading'),
			cssSheetUris: ['/css/moderation/table-page.css']
		);
		
		$html[] = 
		'
		<article>
			<section>
				'.$this->createHeading(__('administrator.report_list.heading'), 1).'
				<section class="table-wrapper">
					<table>
						<tbody>
							<tr>
								<th>'.__('administrator.report_list.user_id').'</th>
								<th>'.__('administrator.report_list.user_ip').'</th>
								<th>'.__('administrator.report_list.username').'</th>
								<th>'.__('administrator.report_list.report_text').'</th>
								<th>'.__('administrator.report_list.entity_uri').'</th>
								<th>'.__('administrator.report_list.user_agent').'</th>
								<th>'.__('administrator.report_list.timestamp').'</th>
								<th>'.__('administrator.report_list.status').'</th>
							</tr>
		';
		
		foreach ($reports as $report)
		{
			$ipAddress = Cryptography::decryptData($report['ip_address']);
			
			$html[] = 
			'
							<tr>
								<td>'.htmlspecialchars($report['id']).'</td>
								<td>'.htmlspecialchars($ipAddress).'</td>
			';
			
			if ($report['username'] !== null)
			{
				$link = Http::buildPath($this->language, 'user', $report['user_uri']);
				
				$html[] =
				'
								<td><a href="'.$link.'">'.htmlspecialchars($report['username']).'</a></td>
								<td>
				';
			}
			else
			{
				$html[] =
				'
								<td>'.__('administrator.report_list.anonymous').'</td>
								<td>
				';
			}
			
			$lines = explode("\n", $report['message']);
			foreach ($lines as $line)
				$html[] = htmlspecialchars($line).'<br>';
			
			$html[] =
			'
								</td>
								<td><a href="'.htmlspecialchars($report['request_uri']).'">'.htmlspecialchars($report['request_uri']).'</a></td>
								<td>'.htmlspecialchars($report['user_agent']).'</td>
								<td>'.htmlspecialchars($report['timestamp_sent']).'</td>
								<td>'.$this->createStatusSelect($report).'</td>
							</tr>
			';
		}
		
		$html[] = 
		'
						</tbody>
					</table>
				</section>
				<section>
					'.$this->createReturnButton($defaultReturnLink, __('base.controls.button.return')).'
				</section>
			</section>
		</article>
		';
		
		$html[] = $this->endRender
		(
			jsScriptUris:
			[
				'/js/moderation/change-report-status.js'
			]
		);
		
		$this->echoHtml($html);
	}
	
	final public function renderUserListPage(array $users): void
	{
		$defaultReturnLink = Http::buildPath($this->language, 'control-panel');
		
		$html[] = $this->startRender
		(
			title: __('administrator.user_list.heading'),
			cssSheetUris: ['/css/moderation/table-page.css']
		);
		
		$html[] = 
		'
		<article>
			<section>
				'.$this->createHeading(__('administrator.user_list.heading'), 1).'
				<section class="table-wrapper">
					<table>
						<tbody>
							<tr>
								<th>'.__('administrator.user_list.id').'</th>
								<th>'.__('administrator.user_list.role').'</th>
								<th>'.__('administrator.user_list.username').'</th>
								<th>'.__('administrator.user_list.email').'</th>
								<th>'.__('administrator.user_list.signed_up').'</th>
								<th>'.__('administrator.user_list.logged_in').'</th>
								<th>'.__('administrator.user_list.fingerprints').'</th>
							</tr>
		';
		
		foreach ($users as $user)
		{
			$separator    = str_repeat(chr(0xFF), 8);
			$fingerprints = explode($separator, $user['fingerprints'] ?? '');
			
			for ($i = 0; $i < count($fingerprints); $i++)
				$fingerprints[$i] = Cryptography::decryptData($fingerprints[$i]);
			$fingerprints = implode(', ', $fingerprints);
			
			$link = Http::buildPath($this->language, 'user', $user['uri']);
			
			$html[] = 
			'
							<tr>
								<td>'.htmlspecialchars($user['id']).'</td>
								<td>'.htmlspecialchars($user['name_en']).'</td>
								<td><a href="'.$link.'">'.htmlspecialchars($user['username']).'</a></td>
								<td>'.htmlspecialchars(Cryptography::decryptData($user['email'])).'</td>
								<td>'.htmlspecialchars($user['timestamp_created']).'</td>
								<td>'.htmlspecialchars($user['timestamp_last_log_in']).'</td>
								<td>'.htmlspecialchars($fingerprints).'</td>
							</tr>
			';
		}
		
		$html[] = 
		'
						</tbody>
					</table>
				</section>
				<section>
					'.$this->createReturnButton($defaultReturnLink, __('base.controls.button.return')).'
				</section>
			</section>
		</article>
		';
		
		$html[] = $this->endRender();
		
		$this->echoHtml($html);
	}
	
	final public function renderFillAlbumEditorPage(array $album, array $discography, string $heading): void
	{
		$defaultReturnLink = Http::buildPath($this->language, 'album', $album['uri']);
		
		$vocalOptions =
		[
			['id' => 0, 'value' => __('administrator.fill_album.has_lyrics_false')],
			['id' => 1, 'value' => __('administrator.fill_album.has_lyrics_true')],
		];
		
		$selectVocal = $this->createSelect
		(
			iteratedOptions: $vocalOptions,
			selectedOption:  $vocalOptions[0],
			keyToShownValue: 'value',
			keyToSentValue:  'id',
			attributes:      ['name' => 'has_vocal[]', 'required' => true]
		);
		
		$html[] = $this->startRender
		(
			title:        $heading,
			cssSheetUris: ['/css/moderation/fill-album-page.css']
		);
		
		// My site supports 3 names: original, transliteration, localization
		$LOCALIZATION_MIN_COUNT = 3;
		
		$html[] = 
		'
		<article>
			<section>
				'.$this->createHeading($heading, 1).'
				<form method="POST" enctype="multipart/form-data" autocomplete="off">
					<table class="has-tooltip" tooltip-id="1">
						<tbody>
							<tr>
								<th>'.__('administrator.fill_album.disc_number').'</th>
								<th>'.__('administrator.fill_album.track_number').'</th>
		';
		
		for ($i = 0; $i < count($discography[0][0]) || $i < $LOCALIZATION_MIN_COUNT; $i++)
		{
			// Could not come up with idea how to use $this->createSelect, so made this time manually
			// It'll definitely break if something in $this->createSelect changes
			
			$html[] = 
			'
								<th>
									<select class="name-type-select old-custom-select" data-column="'.$i.'">
										<option data-type=""                      class="old-custom-select-option" data-required="false"></option>
										<option data-type="original_name[]"       class="old-custom-select-option" data-required="true" >'.__('administrator.fill_album.original_name').'</option>
										<option data-type="transliterated_name[]" class="old-custom-select-option" data-required="true" >'.__('administrator.fill_album.transliterated_name').'</option>
										<option data-type="localized_name[]"      class="old-custom-select-option" data-required="false">'.__('administrator.fill_album.localized_title').'</option>
									</select>
									<section class="custom-select-filler"></section>
								</th>
			';
		}
		
		$html[] = 
		'
								<th>'.__('administrator.fill_album.has_lyrics').'</th>
							</tr>
		';
		
		for ($i = 0; $i < count($discography); $i++)
		{
			for ($j = 0; $j < count($discography[$i]); $j++)
			{
				$html[] = 
				'
							<tr>
								<td><input class="custom-input" type="text" name="disc_number[]" value="'.($i + 1).'" readonly/></td>
								<td><input class="custom-input" type="text" name="track_number[]" value="'.($j + 1).'" readonly/></td>
				';
				
				for ($k = 0; $k < count($discography[$i][$j]) || $k < $LOCALIZATION_MIN_COUNT; $k++)
				{
					$value = htmlspecialchars($discography[$i][$j][$k] ?? '');
					$html[] = 
					'
								<td><input class="custom-input" type="text" data-column-id="'.$k.'" value="'.$value.'"/></td>
					';
				}
				
				$html[] = 
				'
								<td>
									'.$selectVocal.'
								</td>
							</tr>
				';
			}
		}
		
		$html[] = 
		'
						</tbody>
					</table>
					<section class="has-tooltip" tooltip-id="2">
						<section class="page-controls">
							'.$this->createReturnButton($defaultReturnLink, __('base.controls.button.return')).'
							'.$this->createFillerSection().'
							'.$this->createSubmitButton(__('base.controls.button.submit')).'
						</section>
					</section>
				</form>
			</section>
		</article>
		';
		
		/*
		$tooltipWindow = $this->createTooltipWindow();
		$tooltipHeadings = $this->createTooltipHeadingDatalist
		(
			\Localization\TooltipWindow\DefaultHeading,
			\Localization\FillAlbumPage\TooltipHeading\TrackTable,
			\Localization\FillAlbumPage\TooltipHeading\Controls
		);
		$tooltipContents = $this->createTooltipContentDatalist
		(
			\Localization\TooltipWindow\DefaultContent,
			\Localization\FillAlbumPage\TooltipContent\TrackTable,
			\Localization\FillAlbumPage\TooltipContent\Controls
		);
		
		$html[] = 
		'
		'.$tooltipWindow.'
		'.$tooltipHeadings.'
		'.$tooltipContents.'
		';
		*/
		
		$html[] = $this->endRender
		(
			[
				'/js/shared/tooltip-window.js',
				'/js/moderation/fill-album-editor-page.js'
			]
		);
		
		$this->echoHtml($html);
	}
	
	final public function renderFillAlbumPage
	(
		array $album,
		array $discography
	): void
	{
		$this->renderFillAlbumEditorPage
		(
			$album,
			$discography,
			__('administrator.fill_album.heading', ['name' => $album['transliterated_name']])
		);
	}
}
