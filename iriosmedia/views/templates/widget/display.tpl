{**
 * IRIOS Media for PrestaShop: a display placement placed by hand. The storefront JS fills it with the ad of the
 * placement with this tag (Configure → Display), only on that placement's device, and removes nothing when there is
 * no ad: the element is empty and takes no room.
 *
 * @license GPL-2.0-or-later
 *}
<div class="irios-display" data-tag="{$irios_tag|escape:'html':'UTF-8'}"{if $irios_page_type} data-page-type="{$irios_page_type|escape:'html':'UTF-8'}"{/if}></div>
