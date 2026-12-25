import { createUser } from '../../creation_user_utils.js';
import { resendConfirmationEmail, expectResendConfirmationScenario } from '../../resend_confirmation_email.utils.js';
import { getActivationLinkFromMailHog, extractActivationToken, activateUser } from '../../activation_account_utils.js';
import dotenv from 'dotenv';

dotenv.config({ path: '.env.test.local' });

// Récupérer les variable d'environnement
const apiUrl = process.env.API_PLATFORM_URL;

if (!apiUrl) {
  throw new Error('Environment variables are not defined');
}

let { payload } = {};
let { response: resendResponse } = {};
let { message : resendMessage } = {};
let email = "";

describe('Resend confirmation email', () => {

  it('should create an user and resend activation email with success', async () => {

    // === Création d’un utilisateur ===
    ({ payload } = await createUser(apiUrl));
    email = payload.email;

    // === Demande de renvoi de l'email de confirmation ===
    ({ response: resendResponse } = await resendConfirmationEmail(apiUrl, email));
    ({ resend: resendMessage } = await resendResponse.json());

    expect(resendResponse.status).toBe(200);
    expect(resendMessage).toBe('success');

  },5000);

  it('should handle resend request for an account unknown email', async () => {
    
    email = 'unknown@example.com';

    // === Tentative de renvoi de l'email de confirmation avec un email inconnu ===
    ({ response: resendResponse } = await resendConfirmationEmail(apiUrl, email));
    ({ resend: resendMessage } = await resendResponse.json());

    expect(resendResponse.status).toBe(200);    
    expect(resendMessage).toBe('handled');

  },5000);

  it('should handle resend request for an already activated account', async () => {
    
    // === Création d’un utilisateur ===
    ({ payload } = await createUser(apiUrl));

    await new Promise(resolve => setTimeout(resolve, 3000));
    
    email = payload.email;
    
    // ===  Récupération du token pour ce user ===
    const activationLink = await getActivationLinkFromMailHog(email);
    const activationToken = extractActivationToken(activationLink);

    // === Activation de l'utilisateur ===
    await activateUser(apiUrl, activationToken);

    // === Tentative de renvoi de l'email de confirmation pour un utilisateur déjà activé ===
    ({ response: resendResponse } = await resendConfirmationEmail(apiUrl, email));
    ({ resend: resendMessage } = await resendResponse.json());

    expect(resendResponse.status).toBe(200);
    expect(resendMessage).toBe('handled');

  },10000);

  it('should hit the resend limit and receive 429', async () => {

    // === Création d’un utilisateur ===
    ({ payload } = await createUser(apiUrl));

    email = payload.email;

    // === Tentative de renvoi de l'email de confirmation jusqu'à atteindre la limite ===
    await expectResendConfirmationScenario(apiUrl, email, 'rate_limit');

  },5000);

  it('should handle a resend request for an unknown email address', async () => {
   
    email = 'unknown@example.com';
    expect(resendMessage).toBe('handled'); 
    await expectResendConfirmationScenario(apiUrl, email, 'unknown_email_address');

  });

  it('should handle a resend request for an already activated account', async () => {
    
    // === Création d’un utilisateur ===
    ({ payload } = await createUser(apiUrl));
    await new Promise(resolve => setTimeout(resolve, 2000));
    email = payload.email;

    // ===  Récupération du token pour ce user ===
    const activationLink = await getActivationLinkFromMailHog(email);
    const activationToken = extractActivationToken(activationLink);

    // === Activation de l'utilisateur ===
    await activateUser(apiUrl, activationToken);

    // === Tentative de renvoi de l'email de confirmation pour un utilisateur déjà activé ===
    await expectResendConfirmationScenario(apiUrl, email, 'account_already_activated');

  });

});
