<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * What the shopper reads, in the language of the page (ANU-12): the "Sponsored" label and "About this ad" (Digital
 * Services Act, art. 26). Kept here rather than in PrestaShop's translation catalogues so that every store shows them
 * translated without importing anything; a language not listed shows them in English. The back office is always in
 * English (CFG-2).
 */
class Texts
{
    const EN = [
        'sponsored' => 'Sponsored',
        'button' => 'Information about this ad',
        'title' => 'About this ad',
        'why' => 'Why am I seeing this ad?',
        'because' => 'You are seeing this ad because of:',
        'noTargeting' => 'No information about you was used. It is shown to everyone who visits this part of the store.',
        'SEARCH' => 'The search terms you have used.',
        'STORE_CATEGORY' => 'The content or products you are viewing on this page.',
        'PAGE_TYPE' => 'The section of the store you are in (home page, search, product page…).',
        'LOCATION' => 'Your approximate location (country).',
        'LANGUAGE' => 'Your language.',
        'DEVICE' => 'Your device, operating system, browser or carrier.',
        'CUSTOM_PARAM' => 'Information about you held by the store.',
        'SEGMENT' => 'Your activity and history in this store.',
        'ADVERTISER_AUDIENCE' => 'Your previous interaction with the advertiser.',
        'profiling' => 'Information about you was used to choose it. You can change this as explained in the',
        'privacy' => 'privacy policy',
        'advertiser' => 'About the advertiser',
        'name' => 'Advertiser name',
        'payer' => 'Who paid for this ad',
        'unknown' => 'Not available',
        'ok' => 'Got it',
    ];

    const TRANSLATIONS = [
        'es' => [
            'sponsored' => 'Patrocinado',
            'button' => 'Información sobre este anuncio',
            'title' => 'Acerca de este anuncio',
            'why' => '¿Cuál es el motivo de que se muestre este anuncio?',
            'because' => 'Estás viendo este anuncio por lo siguiente:',
            'noTargeting' => 'No se ha usado información sobre ti. Se muestra a todos los que visitan esta parte de la tienda.',
            'SEARCH' => 'Los términos de búsqueda que has utilizado.',
            'STORE_CATEGORY' => 'El contenido o los productos que estás viendo en esta página.',
            'PAGE_TYPE' => 'La sección de la tienda en la que estás (portada, búsqueda, ficha de producto…).',
            'LOCATION' => 'Tu ubicación aproximada (país).',
            'LANGUAGE' => 'Tu idioma.',
            'DEVICE' => 'Tu dispositivo, sistema operativo, navegador u operador.',
            'CUSTOM_PARAM' => 'Información sobre ti que tiene la tienda.',
            'SEGMENT' => 'Tu actividad e historial en esta tienda.',
            'ADVERTISER_AUDIENCE' => 'Tu interacción previa con el anunciante.',
            'profiling' => 'Para elegirlo se ha usado información sobre ti. Puedes cambiarlo como se explica en la',
            'privacy' => 'política de privacidad',
            'advertiser' => 'Acerca del anunciante',
            'name' => 'Nombre del anunciante',
            'payer' => 'Quién pagó este anuncio',
            'unknown' => 'No disponible',
            'ok' => 'He entendido',
        ],
        'fr' => [
            'sponsored' => 'Sponsorisé',
            'button' => 'Informations sur cette annonce',
            'title' => 'À propos de cette annonce',
            'why' => 'Pourquoi cette annonce s\'affiche-t-elle ?',
            'because' => 'Vous voyez cette annonce en raison de :',
            'noTargeting' => 'Aucune information vous concernant n\'a été utilisée. Elle s\'affiche pour tous les visiteurs de cette partie de la boutique.',
            'SEARCH' => 'Les termes de recherche que vous avez utilisés.',
            'STORE_CATEGORY' => 'Le contenu ou les produits que vous consultez sur cette page.',
            'PAGE_TYPE' => 'La section de la boutique où vous vous trouvez (accueil, recherche, fiche produit…).',
            'LOCATION' => 'Votre localisation approximative (pays).',
            'LANGUAGE' => 'Votre langue.',
            'DEVICE' => 'Votre appareil, système d\'exploitation, navigateur ou opérateur.',
            'CUSTOM_PARAM' => 'Des informations vous concernant détenues par la boutique.',
            'SEGMENT' => 'Votre activité et votre historique dans cette boutique.',
            'ADVERTISER_AUDIENCE' => 'Vos interactions précédentes avec l\'annonceur.',
            'profiling' => 'Des informations vous concernant ont été utilisées pour la choisir. Vous pouvez modifier cela comme expliqué dans la',
            'privacy' => 'politique de confidentialité',
            'advertiser' => 'À propos de l\'annonceur',
            'name' => 'Nom de l\'annonceur',
            'payer' => 'Qui a payé cette annonce',
            'unknown' => 'Non disponible',
            'ok' => 'J\'ai compris',
        ],
        'it' => [
            'sponsored' => 'Sponsorizzato',
            'button' => 'Informazioni su questo annuncio',
            'title' => 'Informazioni su questo annuncio',
            'why' => 'Perché vedo questo annuncio?',
            'because' => 'Vedi questo annuncio per i seguenti motivi:',
            'noTargeting' => 'Non è stata usata alcuna informazione su di te. Viene mostrato a tutti i visitatori di questa parte del negozio.',
            'SEARCH' => 'I termini di ricerca che hai usato.',
            'STORE_CATEGORY' => 'I contenuti o i prodotti che stai guardando in questa pagina.',
            'PAGE_TYPE' => 'La sezione del negozio in cui ti trovi (home page, ricerca, scheda prodotto…).',
            'LOCATION' => 'La tua posizione approssimativa (paese).',
            'LANGUAGE' => 'La tua lingua.',
            'DEVICE' => 'Il tuo dispositivo, sistema operativo, browser o operatore.',
            'CUSTOM_PARAM' => 'Informazioni su di te in possesso del negozio.',
            'SEGMENT' => 'La tua attività e la tua cronologia in questo negozio.',
            'ADVERTISER_AUDIENCE' => 'Le tue interazioni precedenti con l\'inserzionista.',
            'profiling' => 'Per sceglierlo sono state usate informazioni su di te. Puoi modificarlo come spiegato nella',
            'privacy' => 'informativa sulla privacy',
            'advertiser' => 'Informazioni sull\'inserzionista',
            'name' => 'Nome dell\'inserzionista',
            'payer' => 'Chi ha pagato questo annuncio',
            'unknown' => 'Non disponibile',
            'ok' => 'Ho capito',
        ],
        'de' => [
            'sponsored' => 'Gesponsert',
            'button' => 'Informationen zu dieser Anzeige',
            'title' => 'Über diese Anzeige',
            'why' => 'Warum sehe ich diese Anzeige?',
            'because' => 'Du siehst diese Anzeige aus folgenden Gründen:',
            'noTargeting' => 'Es wurden keine Informationen über dich verwendet. Sie wird allen angezeigt, die diesen Bereich des Shops besuchen.',
            'SEARCH' => 'Die Suchbegriffe, die du verwendet hast.',
            'STORE_CATEGORY' => 'Die Inhalte oder Produkte, die du auf dieser Seite ansiehst.',
            'PAGE_TYPE' => 'Der Bereich des Shops, in dem du dich befindest (Startseite, Suche, Produktseite…).',
            'LOCATION' => 'Dein ungefährer Standort (Land).',
            'LANGUAGE' => 'Deine Sprache.',
            'DEVICE' => 'Dein Gerät, Betriebssystem, Browser oder Mobilfunkanbieter.',
            'CUSTOM_PARAM' => 'Informationen über dich, die der Shop hat.',
            'SEGMENT' => 'Deine Aktivität und dein Verlauf in diesem Shop.',
            'ADVERTISER_AUDIENCE' => 'Deine bisherigen Interaktionen mit dem Werbetreibenden.',
            'profiling' => 'Zur Auswahl wurden Informationen über dich verwendet. Du kannst das ändern, wie es erklärt wird in der',
            'privacy' => 'Datenschutzerklärung',
            'advertiser' => 'Über den Werbetreibenden',
            'name' => 'Name des Werbetreibenden',
            'payer' => 'Wer hat für diese Anzeige bezahlt',
            'unknown' => 'Nicht verfügbar',
            'ok' => 'Verstanden',
        ],
        'pt' => [
            'sponsored' => 'Patrocinado',
            'button' => 'Informações sobre este anúncio',
            'title' => 'Sobre este anúncio',
            'why' => 'Porque estou a ver este anúncio?',
            'because' => 'Está a ver este anúncio pelo seguinte:',
            'noTargeting' => 'Não foi usada nenhuma informação sobre si. É mostrado a todos os que visitam esta parte da loja.',
            'SEARCH' => 'Os termos de pesquisa que utilizou.',
            'STORE_CATEGORY' => 'O conteúdo ou os produtos que está a ver nesta página.',
            'PAGE_TYPE' => 'A secção da loja em que se encontra (página inicial, pesquisa, página de produto…).',
            'LOCATION' => 'A sua localização aproximada (país).',
            'LANGUAGE' => 'O seu idioma.',
            'DEVICE' => 'O seu dispositivo, sistema operativo, navegador ou operador.',
            'CUSTOM_PARAM' => 'Informações sobre si que a loja tem.',
            'SEGMENT' => 'A sua atividade e histórico nesta loja.',
            'ADVERTISER_AUDIENCE' => 'A sua interação anterior com o anunciante.',
            'profiling' => 'Foram usadas informações sobre si para o escolher. Pode alterar isto como explicado na',
            'privacy' => 'política de privacidade',
            'advertiser' => 'Sobre o anunciante',
            'name' => 'Nome do anunciante',
            'payer' => 'Quem pagou este anúncio',
            'unknown' => 'Não disponível',
            'ok' => 'Entendi',
        ],
    ];

    /**
     * The texts in a language (ISO 639-1 code, "es"), with English for any that is not translated.
     *
     * @return array<string, string>
     */
    public static function forLanguage(string $iso): array
    {
        $iso = strtolower(substr(trim($iso), 0, 2));

        return isset(self::TRANSLATIONS[$iso]) ? self::TRANSLATIONS[$iso] + self::EN : self::EN;
    }
}
