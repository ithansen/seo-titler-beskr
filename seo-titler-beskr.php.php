<?php
/**
 * Plugin Name: SEO Titles+Descriptions
 * Description: Bulk view & edit of SEO titles/descriptions for Woo categories, post categories, posts and pages. Two-way sync, %%variables%%, auto-check, visual status dots.
 * Version: 1.0.9.1
 * Author: Kim Hansen
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class YBCS_Bulk_SEO {
	const META_TITLE  = '_yoast_wpseo_title';
	const META_DESC   = '_yoast_wpseo_metadesc';
	const TAX_PRODUCT = 'product_cat';
	const TAX_BLOG    = 'category';

	private $is_da = false;

	public function __construct(){
		$this->is_da = ( get_locale() === 'da_DK' );

		add_action('admin_menu',[ $this,'menu' ]);
		add_filter('wpseo_title',[ $this,'front_title_term' ],20);
		add_filter('wpseo_metadesc',[ $this,'front_desc_term' ],20);
		add_filter('document_title_parts',[ $this,'core_title_parts' ],999);
		add_action('wpseo_save_term',[ $this,'sync_from_yoast_term' ],20,2);
		add_action('edited_product_cat',[ $this,'sync_from_edit_term' ],20);
		add_action('edited_category',[ $this,'sync_from_edit_term' ],20);
		add_action('save_post',[ $this,'sync_from_edit_post' ],20,2);

		// Settings-link under Plugins-listen
		add_filter('plugin_action_links_' . plugin_basename(__FILE__), [ $this, 'settings_link' ]);
	}

	private function t($da, $en){
		return $this->is_da ? $da : $en;
	}

	public function settings_link($links){
		$label = $this->t('Indstillinger', 'Settings');
		$url   = admin_url('tools.php?page=ybcs-bulk-seo');
		array_unshift($links, '<a href="'.$url.'">'.$label.'</a>');
		return $links;
	}

	public function menu(){
		add_management_page(
			$this->t('SEO Titler+Beskr.', 'SEO Titles+Descriptions'),
			$this->t('SEO Titler+Beskr.', 'SEO Titles+Descriptions'),
			'manage_options',
			'ybcs-bulk-seo',
			[ $this,'render_page' ]
		);
	}

	/* ---------- FRONT ---------- */
	public function front_title_term($title){
		if ( is_tax(self::TAX_PRODUCT) || is_category() ){
			$term=get_queried_object();
			if($term && isset($term->term_id)){
				$t=get_term_meta($term->term_id,self::META_TITLE,true);
				if($t===''){
					$opt=get_option('wpseo_taxonomy_meta');
					if(isset($opt[$term->taxonomy][$term->term_id]['wpseo_title']))
						$t=$opt[$term->taxonomy][$term->term_id]['wpseo_title'];
				}
				if($t!=='')return $this->interpret_tokens($t,$term->name);
			}
		}
		return $title;
	}
	public function front_desc_term($desc){
		if ( is_tax(self::TAX_PRODUCT) || is_category() ){
			$term=get_queried_object();
			if($term && isset($term->term_id)){
				$d=get_term_meta($term->term_id,self::META_DESC,true);
				if($d===''){
					$opt=get_option('wpseo_taxonomy_meta');
					if(isset($opt[$term->taxonomy][$term->term_id]['wpseo_desc']))
						$d=$opt[$term->taxonomy][$term->term_id]['wpseo_desc'];
				}
				if($d!=='')return $this->interpret_tokens($d,$term->name);
			}
		}
		return $desc;
	}
	public function core_title_parts($parts){
		if ( is_tax(self::TAX_PRODUCT) || is_category() ){
			$term=get_queried_object();
			if($term && isset($term->term_id)){
				$t=get_term_meta($term->term_id,self::META_TITLE,true);
				if($t===''){
					$opt=get_option('wpseo_taxonomy_meta');
					if(isset($opt[$term->taxonomy][$term->term_id]['wpseo_title']))
						$t=$opt[$term->taxonomy][$term->term_id]['wpseo_title'];
				}
				if($t!=='')$parts['title']=$this->interpret_tokens($t,$term->name);
			}
		}
		return $parts;
	}

	/* ---------- SYNC ---------- */
	public function sync_from_edit_term($term_id){
		$term=get_term($term_id);
		if($term && isset($term->taxonomy))$this->sync_from_yoast_term($term_id,$term->taxonomy);
	}
	public function sync_from_yoast_term($term_id,$tax){
		if(!in_array($tax,[self::TAX_PRODUCT,self::TAX_BLOG],true))return;
		$opt=get_option('wpseo_taxonomy_meta');
		if(is_array($opt)&&isset($opt[$tax][$term_id])){
			$t=$opt[$tax][$term_id]['wpseo_title']??'';
			$d=$opt[$tax][$term_id]['wpseo_desc'] ??'';
			update_term_meta($term_id,self::META_TITLE,wp_unslash($t));
			update_term_meta($term_id,self::META_DESC, wp_unslash($d));
		}
		clean_term_cache($term_id,$tax);
		wp_cache_flush();
	}
	public function sync_from_edit_post($post_id,$post){
		if(wp_is_post_revision($post_id))return;
		if(!in_array($post->post_type,['post','page'],true))return;
		$t=get_post_meta($post_id,self::META_TITLE,true);
		$d=get_post_meta($post_id,self::META_DESC,true);
		update_post_meta($post_id,self::META_TITLE,wp_unslash($t));
		update_post_meta($post_id,self::META_DESC, wp_unslash($d));
		wp_cache_flush();
	}

	/* ---------- HELPERS ---------- */
	private function interpret_tokens($raw,$context=''){
		if($raw==='')return'';
		$site=get_bloginfo('name');$sep='-';$page='';
		if(isset($_GET['paged'])&&intval($_GET['paged'])>1)$page=$this->t('Side ','Page ').intval($_GET['paged']);
		return trim(str_replace(
			['%%title%%','%%sitename%%','%%sep%%','%%page%%'],
			[$context,$site,$sep,$page],
			$raw
		));
	}
	private function get_current_values($id,$type){
		if(in_array($type,[self::TAX_PRODUCT,self::TAX_BLOG],true)){
			$title=(string)get_term_meta($id,self::META_TITLE,true);
			$desc =(string)get_term_meta($id,self::META_DESC,true);
			if($title===''&&$desc===''){
				$opt=get_option('wpseo_taxonomy_meta');
				if(isset($opt[$type][$id])){
					$title=$opt[$type][$id]['wpseo_title']??'';
					$desc =$opt[$type][$id]['wpseo_desc'] ??'';
				}
			}
			$context=get_term_field('name',$id,$type);
			if($title==='')$title='%%title%% %%sep%% %%sitename%%';
		}else{
			$title=(string)get_post_meta($id,self::META_TITLE,true);
			$desc =(string)get_post_meta($id,self::META_DESC,true);
			$context=get_the_title($id);
			if($title==='')$title='%%title%% %%sep%% %%sitename%%';
			if($desc===''){
				$post=get_post($id);
				if($post)$desc=wp_trim_words(strip_shortcodes(strip_tags($post->post_content)),25);
			}
		}
		$show_t=$this->interpret_tokens($title,$context);
		$show_d=$this->interpret_tokens($desc,$context);
		return[$title,$desc,$show_t,$show_d,$context];
	}
	private function save_values($id,$title,$desc,$type){
		$title=is_string($title)?$title:'';$desc=is_string($desc)?$desc:'';
		if(in_array($type,[self::TAX_PRODUCT,self::TAX_BLOG],true)){
			update_term_meta($id,self::META_TITLE,wp_unslash($title));
			update_term_meta($id,self::META_DESC, wp_unslash($desc));
			$opt=get_option('wpseo_taxonomy_meta');
			if(!is_array($opt))$opt=[];if(!isset($opt[$type]))$opt[$type]=[];
			if(!isset($opt[$type][$id]))$opt[$type][$id]=[];
			$opt[$type][$id]['wpseo_title']=$title;
			$opt[$type][$id]['wpseo_desc']=$desc;
			update_option('wpseo_taxonomy_meta',$opt);
			clean_term_cache($id,$type);
			do_action('wpseo_save_term',$id,$type);
		}else{
			update_post_meta($id,self::META_TITLE,wp_unslash($title));
			update_post_meta($id,self::META_DESC, wp_unslash($desc));
			clean_post_cache($id);
		}
		wp_cache_flush();
	}

	/* ---------- UI ---------- */
	public function render_page(){
		$just_saved=[];
		$type=sanitize_text_field($_GET['type']??self::TAX_PRODUCT);
		$status_filter=sanitize_text_field($_GET['status']??'all');

		if(!empty($_POST['ybcs_nonce'])&&wp_verify_nonce($_POST['ybcs_nonce'],'ybcs_save')){
			$sel=$_POST['ybcs_check']??[];$tit=$_POST['ybcs_title']??[];$des=$_POST['ybcs_desc']??[];
			$type=sanitize_text_field($_POST['ybcs_type']??self::TAX_PRODUCT);
			foreach((array)$sel as$id){
				$id=intval($id);
				$t=$tit[$id]??'';$d=$des[$id]??'';
				$this->save_values($id,$t,$d,$type);
				$just_saved[]=$id;
			}
			echo'<div class="notice notice-success"><p>'.$this->t('Ændringer gemt.','Changes saved.').'</p></div>';
		}

		$search=sanitize_text_field($_GET['s']??'');
		$per=intval($_GET['per']??10);
		if(!in_array($per,[10,30,50,100,-1],true))$per=10;

		echo'<div class="wrap"><h1>'.$this->t('SEO Titler+Beskr.','SEO Titles+Descriptions').'</h1>';

		// Promo/link (lokaliseret tekst)
		echo '<div style="float:right; margin-top:-10px; font-size:15px; font-weight:600;">
		<a href="https://seo-hansen.dk" target="_blank" style="text-decoration:none;">'.
		$this->t('Se alle plugins, SEO-Hansen sælger','See all plugins from SEO-Hansen')
		.'</a></div>';

		echo'<form method="get" style="margin-bottom:4px;display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
		<input type="hidden" name="page" value="ybcs-bulk-seo">
		<label>'.$this->t('Vælg type:','Select type:').'</label>
		<select name="type" style="margin-right:10px;">
			<option value="'.self::TAX_PRODUCT.'"'.selected($type,self::TAX_PRODUCT,false).'>'.$this->t('Woo produktkategorier','Woo product categories').'</option>
			<option value="'.self::TAX_BLOG.'"'.selected($type,self::TAX_BLOG,false).'>'.$this->t('Indlægs-kategorier','Post categories').'</option>
			<option value="post"'.selected($type,'post',false).'>'.$this->t('Indlæg','Posts').'</option>
			<option value="page"'.selected($type,'page',false).'>'.$this->t('Sider','Pages').'</option>
		</select>
		<label>'.$this->t('Vis antal:','Show count:').'</label>
		<select name="per" style="margin-right:10px;">';
			foreach([10,30,50,100,-1]as$v){$t=$v==-1?$this->t('Alle','All'):$v;echo"<option value='{$v}'".selected($per,$v,false).">$t</option>";}
		echo'</select>';
		if(in_array($type,['post','page'],true)){
			echo' <label>'.$this->t('Status:','Status:').'</label>
			<select name="status" style="margin-right:10px;">
				<option value="all"'.selected($status_filter,'all',false).'>'.$this->t('Alle','All').'</option>
				<option value="publish"'.selected($status_filter,'publish',false).'>'.$this->t('Aktive','Published').'</option>
				<option value="draft"'.selected($status_filter,'draft',false).'>'.$this->t('Kladder','Drafts').'</option>
			</select>';
		}
		echo'<input type="search" name="s" value="'.esc_attr($search).'" placeholder="'.$this->t('Søg...','Search...').'" style="margin-right:10px;">
		<button class="button">'.$this->t('Opdater','Update').'</button></form>';

		if(in_array($type,[self::TAX_PRODUCT,self::TAX_BLOG],true)){
			$args=['taxonomy'=>$type,'hide_empty'=>false];
			if($just_saved)$args['include']=$just_saved;
			else{if($search)$args['search']=$search;if($per!==-1)$args['number']=$per;}
			$items=get_terms($args);
			if(is_wp_error($items))$items=[];
		}else{
			$q=['post_type'=>$type,'posts_per_page'=>($per===-1?-1:$per),'s'=>$search];
			if($status_filter!=='all')$q['post_status']=$status_filter; else $q['post_status']=['publish','draft'];
			if($just_saved)$q['post__in']=$just_saved;
			$items=get_posts($q);
		}

		echo'<form method="post" style="overflow-x:auto;">';wp_nonce_field('ybcs_save','ybcs_nonce');
		echo'<input type="hidden" name="ybcs_type" value="'.esc_attr($type).'">';
		echo'<style>
		.ybcs-table th,.ybcs-table td{padding:5px 6px;vertical-align:middle;text-align:left;}
		.ybcs-col-small{width:28px}.ybcs-col-name{width:12%}.ybcs-col-status{width:70px;text-align:center;}
		.status-dot{display:inline-block;width:10px;height:10px;border-radius:50%;vertical-align:middle;}
		.status-active{background:#6fd96f;}
		.status-draft{background:#e74c3c;}
		.ybcs-col-status{width:50px;text-align:center;}
		.ybcs-table td:nth-child(6) textarea,.ybcs-table td:nth-child(7) textarea{width:100%;height:80px;}
		.ybcs-table th:nth-child(4),.ybcs-table th:nth-child(5),.ybcs-table td:nth-child(4),.ybcs-table td:nth-child(5){width:18%;}
		.ybcs-table th:nth-child(6),.ybcs-table th:nth-child(7),.ybcs-table td:nth-child(6),.ybcs-table td:nth-child(7){width:25%;}
		</style>';

		if($type===self::TAX_PRODUCT)$col_label=$this->t('Produkt kategori','Product category');
		elseif($type===self::TAX_BLOG)$col_label=$this->t('Indlægs kategori','Post category');
		elseif($type==='post')$col_label=$this->t('Indlæg','Post');
		elseif($type==='page')$col_label=$this->t('Sider','Page');
		else $col_label=$this->t('Titel','Title');

		$visible_count = is_array($items) ? count($items) : 0;
		echo '<p style="margin:4px 0 8px;font-size:13px;color:#555;">'.
		     ($this->is_da ? 'Viser ' : 'Showing ') . $visible_count .
		     ($this->is_da ? ' elementer' : ' items').'</p>';

		echo'<table class="widefat fixed striped ybcs-table"><thead><tr>
			<th class="ybcs-col-small"><input type="checkbox" id="ybcs-check-all"></th>
			<th class="ybcs-col-name">'.$col_label.'</th>
			<th class="ybcs-col-status">'.$this->t('Status','Status').'</th>
			<th>'.$this->t('Nuværende titel','Current title').'</th>
			<th>'.$this->t('Nuværende beskrivelse','Current description').'</th>
			<th>'.$this->t('Ny titel','New title').'</th>
			<th>'.$this->t('Ny beskrivelse','New description').'</th>
		</tr></thead><tbody>';

		if($items){
			foreach($items as$t){
				$is_tax=in_array($type,[self::TAX_PRODUCT,self::TAX_BLOG],true);
				$id=$is_tax?$t->term_id:$t->ID;
				$name=$is_tax?$t->name:$t->post_title;
				list($rt,$rd,$st,$sd,)= $this->get_current_values($id,$type);
				$status='';
				if(!$is_tax){
					$pstatus=$t->post_status;
					if($pstatus==='publish')$status='<span class="status-dot status-active"></span>';
					elseif($pstatus==='draft')$status='<span class="status-dot status-draft"></span>';
				}
				$edit_label = $this->t('Rediger','Edit');
				$edit_url   = $is_tax ? get_edit_term_link($id, $type) : get_edit_post_link($id);
				$front_url  = $is_tax ? get_term_link($t) : get_permalink($id);

				echo'<tr>
					<td><input type="checkbox" name="ybcs_check[]" value="'.$id.'" class="ybcs-check"></td>
					<td><strong><a href="'.esc_url($front_url).'" target="_blank">'.esc_html($name).'</a></strong><br>
						<small><a href="'.esc_url($edit_url).'" target="_blank">'.$edit_label.'</a></small>
					</td>
					<td>'.$status.'</td>
					<td>'.esc_html($st).'</td>
					<td>'.esc_html($sd).'</td>
					<td><textarea name="ybcs_title['.$id.']" class="ybcs-text">'.esc_textarea($rt).'</textarea></td>
					<td><textarea name="ybcs_desc['.$id.']" class="ybcs-text">'.esc_textarea($rd).'</textarea></td>
				</tr>';
			}
		}else{
			echo'<tr><td colspan="7">'.$this->t('Ingen fundet.','None found.').'</td></tr>';
		}

		echo'</tbody></table><p><button class="button button-primary">'.$this->t('Gem valgte','Save selected').'</button></p></form>';

		// JS (uændret logik, kun tekst farver beholdt)
		echo '<script>
document.addEventListener("DOMContentLoaded", function() {
  const checkAll = document.getElementById("ybcs-check-all");
  if (checkAll) {
    checkAll.addEventListener("change", () => {
      document.querySelectorAll(".ybcs-check").forEach(c => c.checked = checkAll.checked);
    });
  }

  document.querySelectorAll(".ybcs-text").forEach(e => {
    e.addEventListener("input", () => {
      const r = e.closest("tr");
      if (!r) return;
      const c = r.querySelector(".ybcs-check");
      if (c) c.checked = true;
      updateCounter(e);
    });

    const counter = document.createElement("div");
    counter.className = "ybcs-counter";
    e.insertAdjacentElement("afterend", counter);
    updateCounter(e);
  });

  function updateCounter(e) {
    const counter = e.nextElementSibling;
    if (!counter) return;
    const max = e.name.includes("desc") ? 160 : 60;
    const len = e.value.length;
    counter.textContent = "Google " + max + " / " + len;
    counter.style.fontSize = "11px";
    counter.style.color = (len > max ? "#e74c3c" : "#27ae60");
    counter.style.textAlign = "right";
    counter.style.marginTop = "-2px";
    counter.style.marginBottom = "2px";
    counter.style.fontFamily = "monospace";
  }
});
</script></div>';
	}
}

new YBCS_Bulk_SEO();
