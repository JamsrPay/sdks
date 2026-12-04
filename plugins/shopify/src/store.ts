import fs from "node:fs";
import path from "node:path";
import type { ShopInstallation, StoredPaymentSession } from "./types.js";

export interface SessionStore {
  saveShop(shop: ShopInstallation): Promise<void>;
  getShop(shopDomain: string): Promise<ShopInstallation | undefined>;
  saveSession(session: StoredPaymentSession): Promise<void>;
  getBySessionId(sessionId: string): Promise<StoredPaymentSession | undefined>;
  getByPaymentIntentId(paymentIntentId: string): Promise<StoredPaymentSession | undefined>;
}

interface PersistedState {
  shops: Record<string, ShopInstallation>;
  sessions: Record<string, StoredPaymentSession>;
  intentIndex: Record<string, string>;
}

export class MemorySessionStore implements SessionStore {
  protected state: PersistedState = {
    shops: {},
    sessions: {},
    intentIndex: {},
  };

  async saveShop(shop: ShopInstallation): Promise<void> {
    this.state.shops[shop.shopDomain.toLowerCase()] = shop;
  }

  async getShop(shopDomain: string): Promise<ShopInstallation | undefined> {
    return this.state.shops[shopDomain.toLowerCase()];
  }

  async saveSession(session: StoredPaymentSession): Promise<void> {
    this.state.sessions[session.sessionId] = session;
    this.state.intentIndex[session.jamsrpayPaymentIntentId] = session.sessionId;
  }

  async getBySessionId(sessionId: string): Promise<StoredPaymentSession | undefined> {
    return this.state.sessions[sessionId];
  }

  async getByPaymentIntentId(paymentIntentId: string): Promise<StoredPaymentSession | undefined> {
    const sid = this.state.intentIndex[paymentIntentId];
    return sid ? this.state.sessions[sid] : undefined;
  }
}

export class FileSessionStore extends MemorySessionStore {
  private readonly filePath: string;

  constructor(filePath: string) {
    super();
    this.filePath = filePath;
    if (fs.existsSync(filePath)) {
      const raw = fs.readFileSync(filePath, "utf8");
      const parsed = JSON.parse(raw) as Partial<PersistedState>;
      this.state = {
        shops: parsed.shops ?? {},
        sessions: parsed.sessions ?? {},
        intentIndex: parsed.intentIndex ?? {},
      };
    }
  }

  private flush(): void {
    fs.mkdirSync(path.dirname(this.filePath), { recursive: true });
    const tmp = `${this.filePath}.tmp`;
    fs.writeFileSync(tmp, JSON.stringify(this.state, null, 2), "utf8");
    fs.renameSync(tmp, this.filePath);
  }

  async saveShop(shop: ShopInstallation): Promise<void> {
    await super.saveShop(shop);
    this.flush();
  }

  async saveSession(session: StoredPaymentSession): Promise<void> {
    await super.saveSession(session);
    this.flush();
  }
}
