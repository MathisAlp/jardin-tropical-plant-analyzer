/**
 * JavaScript du frontend : ouverture/fermeture du modal, aperçu photo
 * et validation basique du fichier choisi.
 * JavaScript natif uniquement, pas de jQuery.
 */

// Types de fichiers image acceptés.
var JTPA_ALLOWED_TYPES = [ 'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif' ];

// Taille maximale acceptée pour la photo, en octets. On la lit depuis les
// données fournies par WordPress (wp_localize_script), avec une valeur de
// repli à 5 Mo si jtpaFrontendData n'existe pas pour une raison quelconque.
var JTPA_MAX_FILE_SIZE_BYTES = ( window.jtpaFrontendData && window.jtpaFrontendData.maxFileSize ) || ( 5 * 1024 * 1024 );

// Icônes SVG statiques, écrites en dur et contrôlées par le plugin (jamais
// de texte utilisateur mélangé dedans) : c'est pour ça qu'elles peuvent être
// insérées via innerHTML, sur un élément dédié séparé du texte dynamique.
var JTPA_ICON_ALERT_TRIANGLE = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"></path><path d="M12 9v4"></path><path d="M12 17h.01"></path></svg>';
var JTPA_ICON_CHECK = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg>';
var JTPA_ICON_LEAF = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"></path><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"></path></svg>';

// L'API renvoie les noms de maladies/problèmes tout en minuscules. Cette
// fonction corrige uniquement l'affichage (première lettre en majuscule),
// jamais les données elles-mêmes.
function mettreEnMajusculeLaPremiereLettre( texte ) {
	if ( ! texte ) {
		return texte;
	}

	return texte.charAt( 0 ).toUpperCase() + texte.slice( 1 );
}

// On attend que la page soit entièrement chargée avant de chercher les éléments.
document.addEventListener( 'DOMContentLoaded', function () {

	// Les éléments du bouton flottant et du modal.
	var boutonOuverture = document.getElementById( 'jtpa-open-modal' );
	var modal = document.getElementById( 'jtpa-modal-container' );
	var boutonFermeture = document.getElementById( 'jtpa-modal-close' );

	// Les éléments du formulaire d'analyse.
	var formulaire = document.getElementById( 'jtpa-analyzer-form' );
	var inputPhoto = document.getElementById( 'jtpa-photo-input' );
	var zoneErreur = document.getElementById( 'jtpa-file-error' );
	var conteneurApercu = document.getElementById( 'jtpa-preview-container' );
	var imageApercu = document.getElementById( 'jtpa-preview-image' );
	var boutonSubmit = document.getElementById( 'jtpa-submit-button' );

	// Les éléments d'état de l'analyse (chargement, résultat, erreur).
	var etatChargement = document.getElementById( 'jtpa-loading-state' );
	var etatResultat = document.getElementById( 'jtpa-result-state' );
	var etatErreur = document.getElementById( 'jtpa-error-state' );

	// Les éléments du formulaire à cacher une fois le résultat affiché
	// (label, input, bouton "Analyser ma plante"), et le bouton qui permet
	// de recommencer une nouvelle analyse sans fermer le modal.
	var elementsACacherApresResultat = document.querySelectorAll( '.jtpa-upload-control' );
	var boutonReset = document.getElementById( 'jtpa-reset-button' );

	// Les éléments de la zone de dépôt de fichier (texte et label), pour
	// afficher le nom du fichier choisi.
	var dropzoneText = document.getElementById( 'jtpa-dropzone-text' );
	var dropzoneLabel = document.querySelector( '.jtpa-dropzone-label' );

	// Message affiché à la place de l'aperçu quand le navigateur ne sait pas
	// afficher le format choisi (cas du HEIC sur certains navigateurs).
	var messageApercuIndisponible = null;

	// Référence à l'AbortController de la requête d'analyse en cours, pour
	// pouvoir l'annuler si le modal est fermé avant la réponse.
	var requeteEnCours = null;

	// Si l'image d'aperçu ne peut pas être décodée par le navigateur, on la
	// cache et on affiche un message texte à la place dans le conteneur.
	if ( imageApercu !== null ) {
		imageApercu.addEventListener( 'error', function () {
			imageApercu.style.display = 'none';

			if ( conteneurApercu && ! messageApercuIndisponible ) {
				messageApercuIndisponible = document.createElement( 'p' );
				messageApercuIndisponible.textContent = 'Aperçu non disponible pour ce format, mais le fichier est bien sélectionné et sera analysé normalement.';
				conteneurApercu.appendChild( messageApercuIndisponible );
			}
		} );
	}

	/**
	 * Ouvre le modal et place le focus sur le bouton de fermeture.
	 */
	function openModal() {
		if ( ! modal ) {
			return;
		}

		modal.classList.add( 'jtpa-modal-open' );

		if ( boutonFermeture ) {
			boutonFermeture.focus();
		}
	}

	/**
	 * Remet le texte et l'apparence de la zone de dépôt à leur état par
	 * défaut (avant sélection d'un fichier).
	 */
	function reinitialiserDropzoneTexte() {
		if ( dropzoneText ) {
			dropzoneText.textContent = 'Choisissez ou prenez une photo';
		}

		if ( dropzoneLabel ) {
			dropzoneLabel.classList.remove( 'jtpa-dropzone-has-file' );
		}
	}

	/**
	 * Remet le modal dans son état initial : formulaire de sélection de
	 * photo vide et visible, aperçu et résultat cachés.
	 *
	 * Cette fonction centralise la remise à zéro, réutilisée à la fois par
	 * la fermeture du modal et par le bouton "Analyser une nouvelle plante".
	 */
	function resetToUploadState() {
		if ( formulaire ) {
			formulaire.reset();
		}

		reinitialiserDropzoneTexte();

		if ( conteneurApercu ) {
			conteneurApercu.hidden = true;
			conteneurApercu.classList.remove( 'jtpa-preview-compact' );
		}

		if ( zoneErreur ) {
			zoneErreur.textContent = '';
		}

		if ( boutonSubmit ) {
			boutonSubmit.disabled = true;
		}

		if ( etatResultat ) {
			etatResultat.textContent = '';
			etatResultat.hidden = true;
		}

		if ( etatErreur ) {
			etatErreur.textContent = '';
			etatErreur.hidden = true;
		}

		if ( etatChargement ) {
			etatChargement.hidden = true;
		}

		if ( boutonReset ) {
			boutonReset.hidden = true;
		}

		elementsACacherApresResultat.forEach( function ( element ) {
			element.hidden = false;
		} );
	}

	/**
	 * Ferme le modal, réinitialise le formulaire et remet le focus
	 * sur le bouton qui a servi à ouvrir le modal.
	 */
	function closeModal() {
		if ( ! modal ) {
			return;
		}

		modal.classList.remove( 'jtpa-modal-open' );

		if ( boutonOuverture ) {
			boutonOuverture.focus();
		}

		resetToUploadState();

		// On annule la requête réseau en cours (s'il y en a une) pour éviter
		// qu'une réponse tardive ne mette à jour un modal déjà fermé.
		if ( requeteEnCours !== null ) {
			requeteEnCours.abort();
			requeteEnCours = null;
		}
	}

	/**
	 * Crée un élément HTML avec du texte, sans jamais passer par innerHTML.
	 *
	 * On utilise systématiquement createElement + textContent pour tout texte
	 * dynamique, même si ce texte transite par notre propre serveur : c'est
	 * une protection contre l'injection de code (XSS) qui ne coûte rien et
	 * qui reste indispensable pour "advice" et "problems", dont le texte
	 * provient à l'origine d'une API externe.
	 *
	 * @param {string} tag        Le nom de la balise HTML à créer (ex: 'p').
	 * @param {string} texte      Le texte à afficher dans cet élément.
	 * @param {string} [classe]   Une classe CSS optionnelle à ajouter.
	 * @return {HTMLElement}
	 */
	function creerElementTexte( tag, texte, classe ) {
		var element = document.createElement( tag );
		element.textContent = texte;

		if ( classe ) {
			element.className = classe;
		}

		return element;
	}

	/**
	 * Crée un élément <span> contenant une icône SVG statique.
	 *
	 * L'icône (HTML fixe, écrit en dur dans le code, jamais de donnée
	 * dynamique) est insérée via innerHTML sur cet élément dédié, séparé de
	 * tout texte dynamique qui, lui, passe toujours par textContent.
	 *
	 * @param {string} svgHtml Le balisage SVG statique de l'icône.
	 * @param {string} classe  La classe CSS de l'élément.
	 * @return {HTMLElement}
	 */
	function creerIcone( svgHtml, classe ) {
		var span = document.createElement( 'span' );
		span.className = classe;
		span.innerHTML = svgHtml;

		return span;
	}

	/**
	 * Construit et affiche le rendu HTML du résultat d'analyse dans etatResultat.
	 *
	 * @param {Object} resultat Le résultat formaté renvoyé par le serveur
	 *                          (voir JTPA_Result_Formatter côté PHP).
	 */
	function afficherResultat( resultat ) {
		// On vide complètement le conteneur avant de le reconstruire, pour ne
		// pas accumuler les résultats des analyses précédentes.
		if ( etatResultat.replaceChildren ) {
			etatResultat.replaceChildren();
		} else {
			etatResultat.textContent = '';
		}

		// Cas où l'API n'a pas détecté de plante sur la photo : on affiche
		// uniquement le message d'aide, et on s'arrête là.
		if ( false === resultat.is_plant ) {
			etatResultat.appendChild( creerElementTexte( 'p', resultat.caution_message, 'jtpa-no-plant-message' ) );
			return;
		}

		// a. Bloc nom : nom usuel (ou nom scientifique à défaut), et le nom
		// scientifique en complément si les deux sont disponibles.
		var blocNom = document.createElement( 'div' );
		blocNom.className = 'jtpa-result-name-block';

		var texteTitre = resultat.plant_common_name || resultat.plant_name || 'Plante non identifiée avec certitude';
		blocNom.appendChild( creerElementTexte( 'h3', texteTitre, 'jtpa-result-title' ) );

		if ( resultat.plant_common_name && resultat.plant_name ) {
			blocNom.appendChild( creerElementTexte( 'p', resultat.plant_name, 'jtpa-result-latin' ) );
		}

		etatResultat.appendChild( blocNom );

		// b. Bloc badges : confiance de l'identification et état de santé.
		var badgesRow = document.createElement( 'div' );
		badgesRow.className = 'jtpa-badges-row';

		if ( null !== resultat.confidence_percent ) {
			var texteConfiance = resultat.confidence_low
				? 'Confiance faible : ' + resultat.confidence_percent + '%'
				: resultat.confidence_percent + '% de confiance';
			badgesRow.appendChild( creerElementTexte( 'span', texteConfiance, 'jtpa-badge jtpa-badge-confidence' ) );
		}

		if ( true === resultat.is_healthy ) {
			badgesRow.appendChild( creerElementTexte( 'span', 'Plante en bonne santé', 'jtpa-badge jtpa-badge-healthy' ) );
		} else if ( false === resultat.is_healthy ) {
			badgesRow.appendChild( creerElementTexte( 'span', 'Signes de stress', 'jtpa-badge jtpa-badge-warning' ) );
		} else {
			badgesRow.appendChild( creerElementTexte( 'span', 'État de santé incertain', 'jtpa-badge jtpa-badge-neutral' ) );
		}

		etatResultat.appendChild( badgesRow );

		// c. Liste des problèmes détectés, s'il y en a.
		if ( resultat.problems && resultat.problems.length > 0 ) {
			etatResultat.appendChild( creerElementTexte( 'h4', 'Problèmes détectés', 'jtpa-section-label' ) );

			resultat.problems.forEach( function ( probleme ) {
				var carte = document.createElement( 'div' );
				carte.className = 'jtpa-problem-card';
				carte.appendChild( creerIcone( JTPA_ICON_ALERT_TRIANGLE, 'jtpa-problem-icon' ) );
				carte.appendChild( creerElementTexte( 'p', mettreEnMajusculeLaPremiereLettre( probleme.name ) + ' — ' + probleme.probability_percent + '%' ) );

				etatResultat.appendChild( carte );
			} );
		}

		// d. Liste des conseils d'entretien, s'il y en a.
		if ( resultat.advice && resultat.advice.length > 0 ) {
			etatResultat.appendChild( creerElementTexte( 'h4', "Conseils d'entretien", 'jtpa-section-label' ) );

			resultat.advice.forEach( function ( conseil ) {
				var item = document.createElement( 'div' );
				item.className = 'jtpa-advice-item';
				item.appendChild( creerIcone( JTPA_ICON_CHECK, 'jtpa-advice-icon' ) );
				item.appendChild( creerElementTexte( 'p', conseil ) );

				etatResultat.appendChild( item );
			} );
		}

		// e. Message de prudence (l'analyse reste indicative).
		etatResultat.appendChild( creerElementTexte( 'p', resultat.caution_message, 'jtpa-caution' ) );

		// f. Message d'appel à l'action vers Jardin Tropical.
		var cta = document.createElement( 'div' );
		cta.className = 'jtpa-cta';
		cta.appendChild( creerIcone( JTPA_ICON_LEAF, 'jtpa-cta-icon' ) );
		cta.appendChild( creerElementTexte( 'p', resultat.cta_message ) );

		etatResultat.appendChild( cta );
	}

	// Clic sur le bouton flottant → ouverture du modal.
	if ( boutonOuverture !== null ) {
		boutonOuverture.addEventListener( 'click', function () {
			openModal();
		} );
	}

	// Clic sur le bouton de fermeture → fermeture du modal.
	if ( boutonFermeture !== null ) {
		boutonFermeture.addEventListener( 'click', function () {
			closeModal();
		} );
	}

	// Clic sur le bouton de réinitialisation → on revient au formulaire de
	// sélection de photo, sans fermer le modal.
	if ( boutonReset !== null ) {
		boutonReset.addEventListener( 'click', function () {
			resetToUploadState();
		} );
	}

	// Clic sur l'overlay (en dehors de la boîte blanche) → fermeture du modal.
	if ( modal !== null ) {
		modal.addEventListener( 'click', function ( event ) {
			if ( event.target === modal ) {
				closeModal();
			}
		} );
	}

	// Touche "Échap" → fermeture du modal, seulement s'il est ouvert.
	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && modal !== null && modal.classList.contains( 'jtpa-modal-open' ) ) {
			closeModal();
		}
	} );

	// Vérification du fichier choisi par le visiteur.
	if ( inputPhoto !== null ) {
		inputPhoto.addEventListener( 'change', function () {
			var fichier = inputPhoto.files && inputPhoto.files[ 0 ];

			// On efface le résultat/l'erreur d'une éventuelle analyse précédente.
			if ( etatResultat ) {
				etatResultat.textContent = '';
				etatResultat.hidden = true;
			}

			if ( etatErreur ) {
				etatErreur.textContent = '';
				etatErreur.hidden = true;
			}

			// Aucun fichier sélectionné : on remet tout à zéro.
			if ( ! fichier ) {
				if ( conteneurApercu ) {
					conteneurApercu.hidden = true;
				}
				if ( zoneErreur ) {
					zoneErreur.textContent = '';
				}
				if ( boutonSubmit ) {
					boutonSubmit.disabled = true;
				}
				reinitialiserDropzoneTexte();
				return;
			}

			// Certaines versions de Safari iOS renvoient un type MIME vide pour
			// les photos HEIC/HEIF. Ceci est une simple tolérance d'affichage
			// côté client (pas une mesure de sécurité) : on se base alors sur
			// l'extension du nom de fichier. La vraie validation du format se
			// fera côté serveur en Phase 8.
			var typeSembleValide = JTPA_ALLOWED_TYPES.indexOf( fichier.type ) !== -1;

			if ( '' === fichier.type && fichier.name ) {
				var nomEnMinuscule = fichier.name.toLowerCase();
				if ( nomEnMinuscule.endsWith( '.heic' ) || nomEnMinuscule.endsWith( '.heif' ) ) {
					typeSembleValide = true;
				}
			}

			// Le type de fichier n'est pas une image acceptée.
			if ( ! typeSembleValide ) {
				if ( zoneErreur ) {
					zoneErreur.textContent = 'Format non accepté. Utilisez une image JPG, PNG ou WebP.';
				}
				if ( conteneurApercu ) {
					conteneurApercu.hidden = true;
				}
				if ( boutonSubmit ) {
					boutonSubmit.disabled = true;
				}
				inputPhoto.value = '';
				reinitialiserDropzoneTexte();
				return;
			}

			// Le fichier est trop lourd.
			if ( fichier.size > JTPA_MAX_FILE_SIZE_BYTES ) {
				if ( zoneErreur ) {
					var tailleMaxMo = Math.round( window.jtpaFrontendData.maxFileSize / ( 1024 * 1024 ) );
					zoneErreur.textContent = 'Cette image est trop lourde (' + tailleMaxMo + ' Mo maximum).';
				}
				if ( conteneurApercu ) {
					conteneurApercu.hidden = true;
				}
				if ( boutonSubmit ) {
					boutonSubmit.disabled = true;
				}
				inputPhoto.value = '';
				reinitialiserDropzoneTexte();
				return;
			}

			// Le fichier est valide : on efface l'erreur, on affiche le nom du
			// fichier dans la zone de dépôt, et on affiche l'aperçu.
			if ( zoneErreur ) {
				zoneErreur.textContent = '';
			}

			var nomFichier = fichier.name;
			if ( nomFichier.length > 30 ) {
				nomFichier = nomFichier.substring( 0, 30 ) + '…';
			}
			if ( dropzoneText ) {
				dropzoneText.textContent = nomFichier;
			}
			if ( dropzoneLabel ) {
				dropzoneLabel.classList.add( 'jtpa-dropzone-has-file' );
			}

			var lecteur = new FileReader();

			lecteur.addEventListener( 'load', function () {
				if ( imageApercu ) {
					imageApercu.style.display = '';
					imageApercu.src = lecteur.result;
				}
				if ( messageApercuIndisponible ) {
					messageApercuIndisponible.remove();
					messageApercuIndisponible = null;
				}
				if ( conteneurApercu ) {
					conteneurApercu.hidden = false;
				}
				if ( boutonSubmit ) {
					boutonSubmit.disabled = false;
				}
			} );

			lecteur.readAsDataURL( fichier );
		} );
	}

	// Soumission du formulaire : envoi réel de la photo au serveur via AJAX.
	if ( formulaire !== null ) {
		formulaire.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			// On repart d'un état propre : on efface les anciens messages.
			if ( etatErreur ) {
				etatErreur.textContent = '';
				etatErreur.hidden = true;
			}
			if ( etatResultat ) {
				etatResultat.textContent = '';
				etatResultat.hidden = true;
			}
			if ( etatChargement ) {
				etatChargement.hidden = false;
			}
			if ( boutonSubmit ) {
				boutonSubmit.disabled = true;
			}
			if ( inputPhoto ) {
				inputPhoto.disabled = true;
			}

			var fichier = inputPhoto && inputPhoto.files && inputPhoto.files[ 0 ];

			var donneesEnvoi = new FormData();
			donneesEnvoi.append( 'action', 'jtpa_analyze_plant' );
			donneesEnvoi.append( 'nonce', window.jtpaFrontendData ? window.jtpaFrontendData.nonce : '' );
			donneesEnvoi.append( 'jtpa_photo', fichier );

			var urlAjax = window.jtpaFrontendData ? window.jtpaFrontendData.ajaxUrl : '';

			// On garde une référence à ce contrôleur pour pouvoir annuler la
			// requête si le modal est fermé avant d'avoir reçu la réponse.
			var controleurAnnulation = new AbortController();
			requeteEnCours = controleurAnnulation;

			// On n'ajoute jamais d'en-tête Content-Type manuellement avec
			// FormData : le navigateur s'en charge tout seul (avec la bonne
			// "boundary" nécessaire pour un envoi de fichier).
			fetch( urlAjax, {
				method: 'POST',
				body: donneesEnvoi,
				signal: controleurAnnulation.signal,
			} )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( json ) {
					// On utilise toujours .textContent, jamais .innerHTML, pour
					// afficher un message : cela empêche le navigateur d'interpréter
					// le texte comme du HTML/JavaScript, donc protège automatiquement
					// contre l'injection de code. Bonne habitude à garder pour plus
					// tard, quand on affichera de vraies données venant de l'API
					// externe d'analyse.
					if ( json && json.success ) {
						if ( etatResultat && json.data && json.data.result ) {
							afficherResultat( json.data.result );
							etatResultat.hidden = false;

							// S'il s'agit d'un vrai résultat d'analyse (pas juste le
							// message "pas de plante détectée"), on passe en vue
							// compacte : formulaire caché, aperçu réduit, bouton de
							// réinitialisation visible.
							if ( false !== json.data.result.is_plant ) {
								elementsACacherApresResultat.forEach( function ( element ) {
									element.hidden = true;
								} );

								if ( conteneurApercu ) {
									conteneurApercu.classList.add( 'jtpa-preview-compact' );
								}

								if ( boutonReset ) {
									boutonReset.hidden = false;
								}
							}
						}
					} else {
						if ( etatErreur ) {
							etatErreur.textContent = json && json.data && json.data.message ? json.data.message : 'Une erreur est survenue, merci de réessayer.';
							etatErreur.hidden = false;
						}
					}
				} )
				.catch( function ( erreur ) {
					// Une erreur "AbortError" signifie que l'annulation était
					// volontaire (fermeture du modal), pas un vrai échec réseau :
					// on ne fait rien dans ce cas.
					if ( 'AbortError' === erreur.name ) {
						return;
					}

					if ( etatErreur ) {
						etatErreur.textContent = 'Impossible de contacter le serveur, vérifiez votre connexion et réessayez.';
						etatErreur.hidden = false;
					}
				} )
				.finally( function () {
					if ( etatChargement ) {
						etatChargement.hidden = true;
					}
					if ( boutonSubmit ) {
						boutonSubmit.disabled = false;
					}
					if ( inputPhoto ) {
						inputPhoto.disabled = false;
					}

					// La requête est terminée (succès, échec ou annulation) :
					// il n'y a plus rien à annuler.
					requeteEnCours = null;
				} );
		} );
	}
} );
