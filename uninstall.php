<?php
/**
 * Fichier exécuté lors de la désinstallation du plugin.
 *
 * @package Jardin_Tropical_Plant_Analyzer
 */

// WordPress définit cette constante uniquement quand il désinstalle vraiment
// le plugin. Si elle n'existe pas, on arrête tout de suite par sécurité.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Le nettoyage des données (options, tables, etc.) sera ajouté ici plus tard.
