import { createUser } from '../../creation_user_utils.js';
import { activateUser, getActivationLinkFromMailHog, 
  extractActivationToken } from '../../activation_account_utils.js';

// Récupérer les variable d'environnement
const apiUrl = process.env.API_PLATFORM_URL;
const frontEndUrl = process.env.URL_LOGIN_FRONT;

if (!apiUrl || !frontEndUrl) {
  throw new Error('Environment variables are not defined');
}

let activationToken = "";
let response;
let { response: createResponse, payload: payload } = {};

/**
 * Wait for the specified number of milliseconds.
 * @param {number} ms 
 * @returns {Promise<void>} 
 */
async function wait(ms){
  return new Promise(resolve => setTimeout(resolve, ms));
}

/**
 * Retrieve and extract the activation token for a given email.
 * @param {string} email 
 * @returns {Promise<void>}
 */
async function getActivationTokenFromMailHog(email){
  const activationLink = await getActivationLinkFromMailHog(email);
  return extractActivationToken(activationLink);
}

/**
 * Create a new user account.
 * Creates a new user account by calling the createUser function with the API URL.
 * Expects the response status to be 201.
 * @returns {Promise<{response: Response, payload: any}>}
 */
async function createAccount() {
  const { response: createResponse, payload: payload } = await createUser(apiUrl);
  expect(createResponse.status).toBe(201);
  return { response: createResponse, payload: payload };
}

/**
 * Activate the user account using the previously retrieved activation token.
 * Expects the response status to be 302.
 * @returns {Promise<void>}
 */
async function activateAccount(activationToken) {
  ({ response } = await activateUser(apiUrl, activationToken));
  expect(response.status).toBe(302);
  return { response };
}

/**
 * Expect the response to redirect to the login page with the specified activation status.
 * @param {Response} response 
 * @param {*} activationStatus 
 */
function expectActivationRedirect(response, activationStatus) {
  const redirectUrl = response.headers.get('location');
  expect(redirectUrl).toBeDefined();
  expect(redirectUrl).toContain(`${frontEndUrl}/login?activation=${activationStatus}`);
}

describe('Activate User Account', () => {
  it('should create user, retrieve token, and activate successfully', async () => {

    // === Création d’un utilisateur ===
    ({ payload } = await createAccount());

    // Attendre un court instant pour que l'email soit disponible dans MailHog
    await wait(2000);

    // ===  Récupération du token pour ce user ===
    activationToken = await getActivationTokenFromMailHog(payload.email);

    // === Activation de l'utilisateur ===
     ({ response } = await activateAccount(activationToken));

    // === Vérification de la redirection après activation ===
    expectActivationRedirect(response, 'success');

  });

  it('should return a message already activated', async () => {

    // === Création d’un utilisateur ===
    ({ payload } = await createAccount());

    // Attendre un court instant pour que l'email soit disponible dans MailHog
    await wait(2000);

    // ===  Récupération du token pour ce user ===
    activationToken = await getActivationTokenFromMailHog(payload.email);

    // === Première activation du compte ===
    ({ response } = await activateAccount(activationToken));

    // === Vérification de la redirection pour un compte déjà activé ===
    ({ response } = await activateAccount(activationToken));

    // === Vérification de la redirection après activation ===
    expectActivationRedirect(response, 'already_activated');

  });

  it('should return a message invalid token', async () => {

    // === Création d’un utilisateur ===
    ({ payload } = await createAccount());

    // Attendre un court instant pour que l'email soit disponible dans MailHog
    await wait(2000);

    // ===  Récupération du token pour ce user ===
    activationToken = await getActivationTokenFromMailHog(payload.email);

    // === Corruption du token pour le rendre invalide ===
    activationToken +=  `$`;

    // === Activation de l'utilisateur ===
    ({ response } = await activateAccount(activationToken));

    // === Vérification de la redirection après activation ===
    expectActivationRedirect(response, 'invalid');

  });

  it('should return a message token expired', async () => {
    
    // === Création d’un utilisateur ===
    ({ response: createResponse, payload: payload } = await createAccount());

    // Attendre un court instant pour que l'email soit disponible dans MailHog
    await wait(2000);

    // ===  Récupération du token pour ce user ===
    activationToken = await getActivationTokenFromMailHog(payload.email);

    // === Récupération des données de l'utilisateur créé
    const user = await createResponse.json();

    const refreshTokenRequest = await fetch(`${apiUrl}/prepare_activation_token/${user.id}/expired`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
    });

    const refreshTokenResponse = await refreshTokenRequest.json();

    expect(refreshTokenRequest.status).toBe(200);
    expect(refreshTokenResponse.message).toMatch(/Token expired successfully/);

    ({ response } = await activateAccount(activationToken));

    // === Vérification de la redirection après activation ===
    expectActivationRedirect(response, 'expired');

  },10000);

  it('should return a message when activating an already replaced token', async () => {
    
    // === Création d’un utilisateur ===
    ({ response: createResponse, payload: payload } = await createAccount());

    // Attendre un court instant pour que l'email soit disponible dans MailHog
    await wait(2000);

    // ===  Récupération du token pour ce user ===
    activationToken = await getActivationTokenFromMailHog(payload.email);

    // === Récupération des données de l'utilisateur créé
    const user = await createResponse.json();

    const refreshTokenRequest = await fetch(`${apiUrl}/prepare_activation_token/${user.id}/replaced`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
    });

    const refreshTokenResponse = await refreshTokenRequest.json();

    expect(refreshTokenRequest.status).toBe(200);
    expect(refreshTokenResponse.message).toMatch(/Activation token already replaced/);

    ({ response } = await activateAccount(activationToken));
    ({ response } = await activateAccount(activationToken));

    // === Vérification de la redirection après activation ===
    expectActivationRedirect(response, 'replaced');

  },10000);

  it('should return a message when activating a missing active token', async () => {
    
    // === Création d’un utilisateur ===
    ({ response: createResponse, payload: payload } = await createAccount());

    // Attendre un court instant pour que l'email soit disponible dans MailHog
    await wait(2000);

    // ===  Récupération du token pour ce user ===
    activationToken = await getActivationTokenFromMailHog(payload.email);

    // === Récupération des données de l'utilisateur créé
    const user = await createResponse.json();

    const missingTokenRequest = await fetch(`${apiUrl}/prepare_activation_token/${user.id}/missing_active_token`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
    });

    const missingTokenResponse = await missingTokenRequest.json();

    expect(missingTokenRequest.status).toBe(200);
    expect(missingTokenResponse.message).toMatch(/Missing active token/);

    ({ response } = await activateAccount(activationToken));
    ({ response } = await activateAccount(activationToken));

    // === Vérification de la redirection après activation ===
    expectActivationRedirect(response, 'missing_active_token');

  },10000);

  it.skip('should return 429 after max refresh attempts', async () => {
      await testActivateExpiredToken({ apiUrl, tokenExpired, maxAttempts: 3 })
  });

});
