<?php

namespace Sakura\API;

class MyAnimeList
{
	private $username;
	private $sort;

	public function __construct()
	{
		$this->username = iro_opt('my_anime_list_username');
		$this->sort = iro_opt('my_anime_list_sort');
	}

	/**
	 * Get anime list with username from https://myanimelist.net/
	 * @author siroi <mrgaopw@hotmail.com>
	 * @author KotoriK
	 * @author cocdeshijie <cocdeshijie@berkeley.edu>
	 */
	function get_data()
	{
		$bangumi_cache = iro_opt('bangumi_cache', true);
		// Keep the MAL response separate from the Bangumi cache. The old shared key
		// could make one provider consume the other provider's payload.
		$cache_key = 'sakura_mal_cache_' . md5((string) $this->username . '|' . (string) $this->sort);

		if ($bangumi_cache) {
			$cached_body = get_transient($cache_key);
			$cached_content = is_string($cached_body) ? json_decode($cached_body, true) : false;
			if (is_array($cached_content) && (empty($cached_content) || isset($cached_content[0]['anime_url']))) {
				return $cached_content;
			}
		}

		$username = $this->username;
		$sort = 'order=5&status=7';
		switch ((int) $this->sort) {
			case 1: // Status and Last Updated
				$sort = 'order=16&order2=5&status=7';
				break;
			case 2: // Last Updated
				$sort = 'order=5&status=7';
				break;
			case 3: // Status
				$sort = 'order=16&status=7';
				break;
		}
		
		$url = "https://myanimelist.net/animelist/$username/load.json?$sort";
		$args = [
			'headers' => [
				'Host' => 'myanimelist.net',
				'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/78.0.3904.97'
			]
		];
		
		$response = wp_remote_get($url, $args);
		
		if (!is_wp_error($response) && is_array($response) && isset($response['body'])) {
			$body = (string) $response['body'];
			$decoded = json_decode($body, true);

			if ($bangumi_cache && !empty($body) && is_array($decoded)) {
				auto_update_cache($cache_key, $body);
			}

			return is_array($decoded) ? $decoded : false;
		} else {
			return false;
		}
	}

	public function get_all_items()
	{
		$resp = $this->get_data();
		if ($resp === false)
		{
			return "<div>" . __('Backend error', 'sakurairo') . "</div>";
		}
		else
		{
			$html = '';
			$item_count = count($resp);
			$total_episodes = 0;
			foreach ((array)$resp as $item)
			{
				$html .= MyAnimeList::get_item_details($item);
				$total_episodes += $item['num_watched_episodes'];
			}
			$top_info = '<br><div id="template-pagination"><span>' .
			            __('Following ', 'sakurairo') . $item_count . __(' anime.', 'sakurairo') .
			            __(' Watched ', 'sakurairo') . $total_episodes . __(' episodes.', 'sakurairo') .
			            '</span></div>';
			$html = $top_info . $html;
			return $html;
		}
	}

	private static function get_item_details(array $item)
	{
		$url = esc_url('https://myanimelist.net' . (string) ($item['anime_url'] ?? ''));
		$title = (string) ($item['anime_title'] ?? '');
		$title_eng = (string) ($item['anime_title_eng'] ?? '');
		$image = MyAnimeList::get_image((string) ($item['anime_image_path'] ?? ''));

		return '<div class="column">' .
		       '<a class="bangumi-item" href="' . $url . '" target="_blank" rel="nofollow">'
		       . lazyload_img($image, 'bangumi-image', array('alt' => $title)) .
		       '<div class="bangumi-info">' .
		       '<h3 class="bangumi-title" title="' . esc_attr($title) . '">' . esc_html($title) . '</h3>' .
		       '<div class="bangumi-summary"> ' . esc_html($title_eng) . ' </div>' .
		       '<div class="bangumi-status">' .
		       MyAnimeList::bangumi_status($item) .
		       '</div>' .
		       '</div>' .
		       '</a>' .
		       '</div>';
	}

	private static function get_image(string $image_path)
	{
		if (!preg_match('/\/anime(.*?)\./', $image_path, $output) || empty($output[1])) {
			return '';
		}
		return esc_url('https://cdn.myanimelist.net/images/anime/' . rawurlencode($output[1]) . '.jpg');
	}

	private static function bangumi_status(array $item)
	{
		$watched = absint($item['num_watched_episodes'] ?? 0);
		$total = absint($item['anime_num_episodes'] ?? 0);
		switch(absint($item['status'] ?? 0))
		{
			case 2: // Completed
			{
				return '<div class="bangumi-status-bar" style="width: 100%; background: #5cb85c;"></div>' .
				       '<p>' .
				       __('Finished ', 'sakurairo') . $watched . '/' . $total .
				       '</p>';
			}
			case 1: // Watching
			{
				return '<div class="bangumi-status-bar" style="width: '.
				       MyAnimeList::status_percent($item) .
				       '%; background: #0275d8;"></div>' .
				       '<p>' .
				       __('Watching ', 'sakurairo') . $watched . '/' . $total .
				       '</p>';
			}
			case 6: // Plan to watch
			{
				return '<div class="bangumi-status-bar" style="width: 100%; background: #969ea4;"></div>' .
				       '<p>' .
				       __('Planning to Watch ', 'sakurairo') .
				       '</p>';
			}
			case 4: // Dropped
			{
				return '<div class="bangumi-status-bar" style="width: '.
				       MyAnimeList::status_percent($item) .
				       '%; background: #d9534f;"></div>' .
				       '<p>' .
				       __('Dropped ', 'sakurairo') . $watched . '/' . $total .
				       '</p>';
			}
			case 3: // On Hold
			{
				return '<div class="bangumi-status-bar" style="width: '.
				       MyAnimeList::status_percent($item) .
				       '%; background: #f0ad4e;"></div>' .
				       '<p>' .
				       __('Paused ', 'sakurairo') . $watched . '/' . $total .
				       '</p>';
			}
			default: // TODO: other possible status code
			{
				return '';
			}
		}
	}

	private static function status_percent(array $item)
	{
		$total = absint($item['anime_num_episodes'] ?? 0);
		$watched = absint($item['num_watched_episodes'] ?? 0);
		if ($total === 0)
		{
			return 0;
		}
		else
		{
			return min(100, ($watched / $total) * 100);
		}
	}
}
