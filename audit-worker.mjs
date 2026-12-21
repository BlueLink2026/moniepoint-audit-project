import { DurableObject } from "cloudflare:workers";

const required = ["APP_URL","APP_KEY","DB_URL","GCP_KEY_JSON","GCP_PROJECT_ID","BQ_DATASET"];
const unavailable = () => new Response("Dashboard unavailable", {status:503,headers:{"Cache-Control":"no-store"}});
export default {
  async fetch(request, env) {
    const url = new URL(request.url);
    if (url.protocol !== "https:" || url.origin !== env.APP_URL || required.some(k=>!env[k])) return unavailable();
    try {
      return await env.AUDIT.getByName("production").fetch(request);
    } catch {
      return unavailable();
    }
  }
};

export class AuditServer extends DurableObject {
  async fetch(request) {
    const c = this.ctx.container;
    if (!c.running) {
      this.ready = null;
      const env = Object.fromEntries(required.map(k=>[k,this.env[k]]));
      c.start({image:c.images.base,instance:"basic",enableInternet:true,env:{
        ...env, APP_ENV:"production", APP_DEBUG:"false", LOG_CHANNEL:"stderr",
        DB_CONNECTION:"pgsql", DB_SSLMODE:"require", SESSION_DRIVER:"database",
        SESSION_SECURE_COOKIE:"true", CACHE_STORE:"database", QUEUE_CONNECTION:"sync",
        GCP_KEY_FILE:"/run/audit-google.json", BQ_ALLOW_LOCAL_FALLBACK:"false"
      }});
    }
    await c.setInactivityTimeout(180000);
    const port = c.getTcpPort(80);
    const url = new URL(request.url);
    url.protocol = "http:";
    const forward = new Request(url, request);
    for (const key of [...forward.headers.keys()]) {
      if (/^(host|forwarded|x-forwarded-.*)$/i.test(key)) forward.headers.delete(key);
    }
    this.ready ??= this.waitForServer(port,url.origin).catch(error=>{this.ready=null;throw error});
    await this.ready;
    try {
      const upstream = await port.fetch(forward);
      const response = new Response(upstream.body, upstream);
      response.headers.set("Cache-Control","private, no-store");
      return response;
    } catch (err) { this.ready=null; throw err; }
  }

  async waitForServer(port, origin) {
    for (let i=0;i<60;i++) {
      try {
        const r=await port.fetch(origin+"/up",{signal:AbortSignal.timeout(1500)});
        await r.body?.cancel();
        if(r.ok) return;
      } catch {}
      await scheduler.wait(300);
    }
    throw new Error("Laravel startup failed");
  }
}
