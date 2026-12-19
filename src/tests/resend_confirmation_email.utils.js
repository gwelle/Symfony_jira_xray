/**
 * Renvoie un email de confirmation via l'API
 * @param {*} apiUrl 
 * @param {*} emailUser
 * @returns {Promise<{response: Response}>} La réponse de l'API
 */
export async function resendConfirmationEmail(apiUrl, emailUser) {
  const response = await fetch(`${apiUrl}/resend_activation_account`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/ld+json',
      'Accept': 'application/ld+json, application/json, */*;q=0.8'
    },
    body: JSON.stringify({email: emailUser})
  });

  return { response };
}

/**
 * Teste les différents scénarios de renvoi d'email de confirmation.
 * @param {string} apiUrl URL de l'API
 * @param {string} email Adresse email de l'utilisateur
 * @param {'rate_limit'|'unknown_email_address'|'account_already_activated'} scenario Scénario à tester
 * @returns {Promise<void>}
 */
export async function expectResendConfirmationScenario(apiUrl, email, scenario) {

    let resendResponse;
    let resendMessage;
    let attempts = 0;           // nombre de tentatives valides réussies
    const maxAttempts = 2;      // nombre maximum de tentatives valides autorisées
    let rateLimitReached = false; // indique si la limite de renvoi a été atteinte

    //console.log(`Début du test : ${email}`);

    // Effectue les tentatives autorisées, puis une dernière pour vérifier le blocage.
    while (attempts <= maxAttempts) {
      //console.log(`\n--- Tentative ${attempts + 1} ---`);
      ({ response: resendResponse } = await resendConfirmationEmail(apiUrl, email));
      ({ resend: resendMessage } = await resendResponse.json());

      //console.log('Statut HTTP :', resendResponse.status);
      //console.log('Message serveur :', resendMessage);
      
      // === Renvoi accepté puis on incrémente le compteur ===
      if (resendResponse.status === 200 && resendMessage === 'success') {
        attempts++;
        //console.log('Renvoi accepté.');
        //console.log('Nombre de renvois réussis :', attempts);
      }

      // === Adresse inconnue ou compte déjà activé ===
      else if (resendResponse.status === 200 && resendMessage === 'handled') {
        //console.log('Demande traitée : adresse inconnue ou compte déjà activé.');
        break;
      }

      // === Limite atteinte ===
      else if (resendResponse.status === 429) {
        //console.log('Limite de renvoi atteinte : HTTP 429.');
        rateLimitReached = true;
        break;
      }

      // === Erreur serveur ===
      else if (resendResponse.status === 500) {
        throw new Error(`Server error: ${resendMessage}`);
      }

      else {
        throw new Error(`Unexpected status ${resendResponse.status}: ${JSON.stringify(resendMessage)}`);
      }

      // petite pause pour éviter d’enchaîner trop vite
      await new Promise(resolve => setTimeout(resolve, 300));
    }
    //console.log('Test terminé.');
    //console.log('Nombre de renvois réussis :', attempts);
    //console.log('Limite de renvoi atteinte :', rateLimitReached);

    if (scenario === 'rate_limit') {
      expect(attempts).toBe(maxAttempts); // Vérifie que toutes les tentatives autorisées ont été acceptées.
      expect(rateLimitReached).toBe(true); // Vérifie que la limite de renvoi a été atteinte
      expect(resendResponse.status).toBe(429);
      expect(resendMessage).toMatch(/many_too_requests/); 
    }
    else if (scenario === 'unknown_email_address' || scenario === 'account_already_activated') {
      expect(attempts).toBe(0);
      expect(rateLimitReached).toBe(false);
      expect(resendResponse.status).toBe(200);
      expect(resendMessage).toBe('handled');
    }
    else {
      throw new Error(`Unknown scenario: ${scenario}`);
  }
}