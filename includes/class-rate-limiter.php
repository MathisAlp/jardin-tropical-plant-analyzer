<?php
/**
 * Limite le nombre d'analyses gratuites par visiteur et par jour.
 *
 * @package Jardin_Tropical_Plant_Analyzer
 */

// Si ce fichier est appelé directement en dehors de WordPress, on arrête tout.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe JTPA_Rate_Limiter.
 *
 * Compte, sans compte ni cookie, combien de fois un même visiteur (identifié
 * par son adresse IP) a utilisé l'analyse aujourd'hui, et bloque au-delà
 * d'un certain nombre de tentatives.
 */
class JTPA_Rate_Limiter {

	/**
	 * Récupère l'adresse IP du visiteur actuel.
	 *
	 * On utilise volontairement REMOTE_ADDR (l'adresse IP réelle de la
	 * connexion TCP) plutôt que des en-têtes comme X-Forwarded-For : ces
	 * en-têtes peuvent être falsifiés par le visiteur lui-même tant que le
	 * site n'est pas derrière un proxy/CDN de confiance connu. À revoir si un
	 * CDN est ajouté un jour.
	 *
	 * @return string
	 */
	private static function get_client_ip() {
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			return $_SERVER['REMOTE_ADDR'];
		}

		return '0.0.0.0';
	}

	/**
	 * Construit la clé de transient utilisée pour compter les requêtes.
	 *
	 * On calcule un hash de l'adresse IP (mélangée avec le sel de sécurité de
	 * WordPress) plutôt que de stocker l'IP en clair dans la base de données.
	 * On ajoute aussi la date du jour dans la clé : ainsi, un nouveau quota
	 * démarre naturellement chaque jour, sans avoir à écrire de logique de
	 * réinitialisation à la main.
	 *
	 * @return string
	 */
	private static function get_transient_key() {
		$hash = substr( hash( 'sha256', self::get_client_ip() . wp_salt() ), 0, 32 );

		return 'jtpa_rl_' . $hash . '_' . gmdate( 'Y-m-d' );
	}

	/**
	 * Indique si le visiteur actuel a atteint sa limite d'analyses du jour.
	 *
	 * @return bool
	 */
	public static function is_rate_limited() {
		// Les administrateurs connectés ne sont jamais limités, pour pouvoir
		// tester le plugin sans se bloquer eux-mêmes.
		if ( current_user_can( 'manage_options' ) ) {
			return false;
		}

		$nombre_utilisations = get_transient( self::get_transient_key() );

		// Pas encore de tentative aujourd'hui : le visiteur n'est pas limité.
		if ( false === $nombre_utilisations ) {
			return false;
		}

		return $nombre_utilisations >= JTPA_DEFAULT_MAX_REQUESTS_PER_DAY;
	}

	/**
	 * Enregistre une nouvelle utilisation pour le visiteur actuel.
	 */
	public static function increment_usage() {
		// Cohérent avec is_rate_limited() : les administrateurs connectés ne
		// sont pas comptabilisés.
		if ( current_user_can( 'manage_options' ) ) {
			return;
		}

		$cle                  = self::get_transient_key();
		$nombre_utilisations  = get_transient( $cle );

		if ( false === $nombre_utilisations ) {
			$nombre_utilisations = 0;
		}

		set_transient( $cle, $nombre_utilisations + 1, DAY_IN_SECONDS );
	}
}
