import http from 'k6/http';
import { check, fail } from 'k6';
import { randomFirstName, randomLastName, randomEmail, randomPasswordPair } from '../../creation_user_utils.js';
import { Trend } from 'k6/metrics';
import { htmlReport } from 'https://raw.githubusercontent.com/benc-uk/k6-reporter/3.0.4/dist/bundle.js';

const profiles = {
  baseline_1_10 : {
    vus: 1,
    iterations: 10
  },
  baseline_1_20 : {
    vus: 1,
    iterations: 20
  },
  baseline_5_20 : {
    vus: 5,
    iterations: 20
  },
  baseline_5_50: {
    vus: 5,
    iterations: 50
  },
  baseline_10_50: {
    vus: 10,
    iterations: 50
  },
  baseline_15_50: {
    vus: 15,
    iterations: 50
  },
  baseline_20_50: {
    vus: 15,
    iterations: 50
  }
}

const selectedProfile = __ENV.TEST_PROFILE || 'baseline_1_10';
const config = profiles[selectedProfile];

if (!config) {
  throw new Error(`Profil inconnu : ${selectedProfile}`);
}

// Configuration des options de test basées sur le profil sélectionné
export const options = {
    scenarios: { 
      creation_account: { 
        executor: 'per-vu-iterations', // type d'exécution : per-vu-iterations
        vus: config.vus,                   // Nombre d'utilisateurs virtuels
        iterations: config.iterations            // Nombre d'itérations par utilisateur virtuel
    }
  },
    thresholds: {
      // Seuils de performance pour les requêtes HTTP
      // Moyenne en dessous de 1000ms, 
      // Médiane en dessous de 1000ms, 
      // 95% en dessous de 1400ms, 
      // 99% en dessous de 1400ms
      http_req_duration: [
        'avg<1000', 
        'med<1000',
        'p(95)<1400', 
        'p(99)<1400'
      ]
  }
};

// Trend pour mesurer la durée de création de compte
const creationAccountTrend = new Trend('creation_account_duration');

/**
 * Function to create a user account
 * This function sends a POST request to create a new user and checks the response
 */
export default function createUserTest() {

  // Load the API URL from environment variables
  const API_URL = __ENV.API_PLATFORM_URL;
  if (!API_URL) {
    throw new Error('API_PLATFORM_URL est absente des variables d’environnement');
  }

  const { plainPassword, confirmationPassword } = randomPasswordPair();
  // Define the payload for creating a user account
  const payload = JSON.stringify({
      email: randomEmail(),
      firstName: randomFirstName(),
      lastName: randomLastName(),
      plainPassword: plainPassword,
      confirmationPassword: confirmationPassword,
  });

  // Set the request headers
  const params = {
    headers: {
      'Content-Type': 'application/json',
    },
    tags: {
    vu: String(__VU), // Identifie l'utilisateur virtuel qui effectue la requête
    iteration: String(__ITER), // identifie le numéro de l'itération effectuée par cet utilisateur virtuel
  }
  };

  // Send the POST request to create a user account
  const res = http.post(`${API_URL}`, payload, params);

  // Check the response status and time
  check(res, {
    'is status 201': (r) => r.status === 201,
    'response time < 1400ms (per request)':  (r) => r.timings.duration < 1400
    }
  );
  // Ajouter la durée de la requête au Trend
  creationAccountTrend.add(res.timings.duration);

  // Log error details
  if (res.status !== 201) {
    fail(`Erreur: status=${res.status}, body=${res.body}`);
  }
}

/**
 * Handle the summary of the test run
 * This function generates a JSON report of the test results
 * @param {Object} data - The summary data of the test run
 * @returns {Object} - An object mapping file paths to report contents
 * The returned object should have file paths as keys and the corresponding report contents as values.
 */
export function handleSummary(data) {
    return {
        'src/tests/Performance/creation/reports/creation_response_times.json': 
          JSON.stringify(data, null, 2),
        'src/tests/Performance/creation/reports/creation_response_times.html': 
          htmlReport(data),
    };
}