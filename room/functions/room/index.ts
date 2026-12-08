// Supabase Edge Function "room". Secrets (set by SURESH in Supabase -> Edge Functions -> Secrets, never in the repo):
// R2_ACCOUNT_ID, R2_ACCESS_KEY_ID, R2_SECRET_ACCESS_KEY, R2_BUCKET, BUNNY_LIBRARY_ID, BUNNY_API_KEY, BUNNY_CDN_HOST, ADMIN_HASH.
// SUPABASE_URL and SUPABASE_SERVICE_ROLE_KEY are provided by Supabase.
import { makeRoom } from "./core.ts";
import { supabaseStore } from "./store.ts";

const env = Deno.env.toObject();
const handle = makeRoom(env, supabaseStore(env.SUPABASE_URL, env.SUPABASE_SERVICE_ROLE_KEY));
Deno.serve(handle);
