<?php
/**
 * Transforme la réponse brute de l'API Plant.id en données propres et
 * prévisibles, prêtes à être affichées (sans construire de HTML ici).
 *
 * @package Jardin_Tropical_Plant_Analyzer
 */

// Si ce fichier est appelé directement en dehors de WordPress, on arrête tout.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe JTPA_Result_Formatter.
 *
 * La réponse de l'API Plant.id est une structure JSON complexe, avec
 * beaucoup de champs optionnels. Cette classe la "aplatit" en un tableau PHP
 * simple, avec des clés fixes et des valeurs par défaut sûres, pour que le
 * reste du plugin n'ait jamais à se soucier de la structure brute de l'API.
 */
class JTPA_Result_Formatter {

	/**
	 * En dessous de ce taux de confiance (30%), on considère l'identification
	 * comme peu fiable et on le signale au visiteur.
	 *
	 * @var float
	 */
	const LOW_CONFIDENCE_THRESHOLD = 0.3;

	/**
	 * On ignore les problèmes de santé dont la probabilité est inférieure à
	 * ce seuil (15%) : en dessous, ce sont des hypothèses trop incertaines
	 * pour être utiles au visiteur, et les afficher risquerait de l'inquiéter
	 * ou de le perdre inutilement.
	 *
	 * @var float
	 */
	const MIN_PROBLEM_PROBABILITY = 0.15;

	/**
	 * Nombre maximal de problèmes de santé affichés, même si l'API en
	 * détecte davantage : au-delà, la liste devient difficile à lire et
	 * n'aide plus le visiteur à agir.
	 *
	 * @var int
	 */
	const MAX_PROBLEMS_SHOWN = 3;

	/**
	 * Nombre maximal de conseils affichés au total, toutes catégories de
	 * traitement confondues (prevention, biological, chemical) : on reste
	 * simple et digeste pour un visiteur non-expert, comme demandé dans le
	 * cahier des charges initial.
	 *
	 * @var int
	 */
	const MAX_ADVICE_ITEMS = 5;

	/**
	 * Met en forme la réponse brute de l'API en un tableau simple et sûr.
	 *
	 * @param array $raw_result Le tableau PHP décodé de la réponse JSON de l'API.
	 * @return array Voir le corps de la méthode pour le détail des clés.
	 */
	public static function format( array $raw_result ) {
		// Étape a : on descend dans la structure de la réponse. Si 'result'
		// est absent, on continue quand même avec un tableau vide plutôt que
		// de provoquer une erreur PHP.
		$result = $raw_result['result'] ?? array();

		// Étape b : si l'API n'a pas donné son avis sur "est-ce une plante ?",
		// on suppose que oui plutôt que de bloquer injustement le visiteur -
		// il vaut mieux montrer un résultat imparfait que refuser une photo
		// qui était pourtant valable.
		$is_plant = $result['is_plant']['binary'] ?? true;

		// Étape c : si ce n'est clairement pas une plante, on s'arrête ici et
		// on retourne une structure minimale avec un message d'aide.
		if ( false === $is_plant ) {
			return array(
				'is_plant'           => false,
				'plant_name'         => null,
				'plant_common_name'  => null,
				'confidence_percent' => null,
				'confidence_low'     => false,
				'is_healthy'         => null,
				'problems'           => array(),
				'advice'             => array(),
				'caution_message'    => "Nous n'avons pas réussi à détecter de plante sur cette photo. Essayez une photo plus rapprochée, bien centrée sur la plante, avec un bon éclairage.",
				'cta_message'        => self::get_cta_message(),
			);
		}

		// Étape d : on récupère la suggestion d'espèce la plus probable
		// (l'API les trie déjà par probabilité décroissante), on ne prend que
		// la première.
		$suggestions        = $result['classification']['suggestions'] ?? array();
		$plant_name         = null;
		$plant_common_name  = null;
		$confidence_percent = null;
		$confidence_low     = false;

		if ( ! empty( $suggestions ) ) {
			$suggestion = $suggestions[0];

			$plant_name = $suggestion['name'] ?? null;

			$common_names = $suggestion['details']['common_names'] ?? array();
			if ( is_array( $common_names ) && ! empty( $common_names ) ) {
				$plant_common_name = $common_names[0];
			}

			$probability        = $suggestion['probability'] ?? 0;
			$confidence_percent = (int) round( $probability * 100 );
			$confidence_low     = $probability < self::LOW_CONFIDENCE_THRESHOLD;
		}

		// Étape e : "is_healthy" peut être true, false, ou absent (null).
		// On garde bien la différence entre "en bonne santé" et "on ne sait
		// pas", plutôt que de forcer une valeur par défaut trompeuse.
		$is_healthy = $result['is_healthy']['binary'] ?? null;

		// Étape f : on ne construit la liste des problèmes que si l'API a
		// explicitement dit que la plante n'est PAS en bonne santé (false).
		// Si "is_healthy" est null (information absente), on ne suppose rien.
		$problems = array();

		if ( false === $is_healthy ) {
			$disease_suggestions = $result['disease']['suggestions'] ?? array();

			foreach ( $disease_suggestions as $disease_suggestion ) {
				if ( count( $problems ) >= self::MAX_PROBLEMS_SHOWN ) {
					break;
				}

				$probability = $disease_suggestion['probability'] ?? 0;

				if ( $probability < self::MIN_PROBLEM_PROBABILITY ) {
					continue;
				}

				$nom_local = $disease_suggestion['details']['local_name'] ?? null;
				$nom       = $nom_local ?? ( $disease_suggestion['name'] ?? '' );

				$problems[] = array(
					'name'                => $nom,
					'probability_percent' => (int) round( $probability * 100 ),
				);
			}
		}

		// Étape g : on construit les conseils. Si on a un premier problème
		// avec des conseils de traitement fournis par l'API, on les utilise
		// (ils sont déjà en français grâce à language=fr). Sinon, on retombe
		// sur une liste de conseils génériques d'entretien.
		$advice = array();

		if ( ! empty( $problems ) && isset( $result['disease']['suggestions'][0]['details']['treatment'] ) ) {
			$treatment = $result['disease']['suggestions'][0]['details']['treatment'];

			// L'API renvoie, pour chaque catégorie, un TABLEAU de plusieurs
			// phrases (pas une seule phrase) : on aplatit donc ces listes en
			// ajoutant chaque phrase individuellement à 'advice', plutôt que
			// d'y ajouter le tableau entier comme un seul élément.
			foreach ( array( 'prevention', 'biological', 'chemical' ) as $type_traitement ) {
				if ( empty( $treatment[ $type_traitement ] ) || ! is_array( $treatment[ $type_traitement ] ) ) {
					continue;
				}

				foreach ( $treatment[ $type_traitement ] as $phrase ) {
					$advice[] = $phrase;

					if ( count( $advice ) >= self::MAX_ADVICE_ITEMS ) {
						break 2;
					}
				}
			}
		}

		if ( empty( $advice ) ) {
			$advice = self::get_generic_advice();
		}

		return array(
			'is_plant'           => true,
			'plant_name'         => $plant_name,
			'plant_common_name'  => $plant_common_name,
			'confidence_percent' => $confidence_percent,
			'confidence_low'     => $confidence_low,
			'is_healthy'         => $is_healthy,
			'problems'           => $problems,
			'advice'             => $advice,
			'caution_message'    => self::get_caution_message(),
			'cta_message'        => self::get_cta_message(),
		);
	}

	/**
	 * Conseils d'entretien génériques, utilisés quand l'API ne fournit pas
	 * de conseil de traitement spécifique (pas de problème détecté, ou pas
	 * de détail "treatment" disponible pour ce problème).
	 *
	 * @return array
	 */
	private static function get_generic_advice() {
		return array(
			"Vérifiez que l'arrosage n'est pas trop fréquent : laissez le dessus du terreau sécher entre deux arrosages.",
			'Placez la plante dans une zone lumineuse, sans soleil direct trop fort.',
			'Retirez les feuilles abîmées ou jaunies pour favoriser une repousse saine.',
			'Vérifiez que le pot permet un bon drainage, sans eau stagnante en dessous.',
		);
	}

	/**
	 * Message rappelant que l'analyse automatique reste indicative.
	 *
	 * @return string
	 */
	private static function get_caution_message() {
		return 'Cette analyse est indicative. Pour un diagnostic plus précis, vous pouvez contacter Jardin Tropical.';
	}

	/**
	 * Message d'appel à l'action vers Jardin Tropical, affiché avec chaque résultat.
	 *
	 * @return string
	 */
	private static function get_cta_message() {
		return "Besoin d'un accompagnement personnalisé ? L'équipe Jardin Tropical peut vous aider à diagnostiquer et entretenir vos plantes.";
	}
}
