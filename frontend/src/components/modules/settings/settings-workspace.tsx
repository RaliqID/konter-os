"use client";

import {
  Building2,
  Plus,
  RefreshCw,
  Save,
  Store,
  Users,
  X,
} from "lucide-react";
import { useId, useState } from "react";

import { PageHeader } from "@/components/shell/page-header";
import { Banner } from "@/components/states/banner";
import { Empty } from "@/components/states/empty";
import { Error as ErrorState } from "@/components/states/error";
import { Loading } from "@/components/states/loading";
import { StaleBanner } from "@/components/states/stale-banner";
import { apiErrorMessage, apiGet, apiPost, apiRequest, ensureCsrfCookie } from "@/lib/api";
import { asRecord, readString, type JsonRecord } from "@/lib/response";
import { useResource } from "@/lib/use-resource";

const SETTINGS_ENDPOINT = "/api/v1/settings";
const PROFILE_ENDPOINT = "/api/v1/settings/profile";
const USERS_ENDPOINT = "/api/v1/settings/users";

interface TenantProfile {
  readonly id: string;
  readonly name: string;
  readonly businessCutoffTime: string;
}

interface BranchRow {
  readonly id: string;
  readonly name: string;
  readonly address: string | null;
}

interface StaffUserRow {
  readonly id: string;
  readonly name: string;
  readonly email: string;
  readonly roleCode: string;
}

interface SettingsData {
  readonly tenant: TenantProfile | null;
  readonly branches: BranchRow[];
  readonly users: StaffUserRow[];
}

function parseTenant(raw: unknown): TenantProfile | null {
  const rec = asRecord(raw);
  if (!rec) return null;
  const id = readString(rec, "id") ?? "tenant";
  const name = readString(rec, "name");
  if (name === null) return null;
  return {
    id,
    name,
    businessCutoffTime: readString(rec, "business_cutoff_time") ?? "",
  };
}

function parseBranch(record: JsonRecord): BranchRow | null {
  const id = readString(record, "id");
  const name = readString(record, "name");
  if (id === null || name === null) return null;
  return {
    id,
    name,
    address: readString(record, "address"),
  };
}

function parseUser(record: JsonRecord): StaffUserRow | null {
  const id = readString(record, "id");
  const name = readString(record, "name");
  const email = readString(record, "email");
  if (id === null || name === null || email === null) return null;
  const roleFromRoles =
    Array.isArray(record.roles) && typeof record.roles[0] === "string" ? record.roles[0] : null;
  return {
    id,
    name,
    email,
    roleCode:
      roleFromRoles ?? readString(record, "role_code") ?? readString(record, "role") ?? "kasir",
  };
}

function parseSettingsResponse(payload: unknown): SettingsData {
  const outer = asRecord(payload);
  const root = outer ? (asRecord(outer.data) ?? outer) : null;
  if (!root) {
    return { tenant: null, branches: [], users: [] };
  }
  const rawBranches = Array.isArray(root.branches) ? root.branches : [];
  const rawUsers = Array.isArray(root.users) ? root.users : [];

  const branches: BranchRow[] = [];
  for (const item of rawBranches) {
    const rec = asRecord(item);
    if (rec) {
      const parsed = parseBranch(rec);
      if (parsed) branches.push(parsed);
    }
  }

  const users: StaffUserRow[] = [];
  for (const item of rawUsers) {
    const rec = asRecord(item);
    if (rec) {
      const parsed = parseUser(rec);
      if (parsed) users.push(parsed);
    }
  }

  return {
    tenant: parseTenant(root.tenant),
    branches,
    users,
  };
}

function ProfileForm({
  tenant,
  onSaved,
  onError,
}: {
  readonly tenant: TenantProfile;
  readonly onSaved: () => Promise<void>;
  readonly onError: (msg: string) => void;
}) {
  const [name, setName] = useState(tenant.name);
  const [businessCutoffTime, setBusinessCutoffTime] = useState(tenant.businessCutoffTime);
  const [isSaving, setIsSaving] = useState(false);

  const nameId = useId();
  const cutoffId = useId();

  async function handleSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!name.trim()) {
      onError("Nama konter wajib diisi.");
      return;
    }
    setIsSaving(true);
    try {
      await ensureCsrfCookie();
      await apiRequest<unknown>(PROFILE_ENDPOINT, {
        method: "PUT",
        body: {
          name: name.trim(),
          business_cutoff_time: businessCutoffTime.trim() || null,
        },
      });
      await onSaved();
    } catch (error: unknown) {
      onError(apiErrorMessage(error));
    } finally {
      setIsSaving(false);
    }
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-4">
      <div className="grid gap-4 sm:grid-cols-2">
        <div>
          <label htmlFor={nameId} className="mb-1 block text-xs font-medium text-foreground">
            Nama Konter
          </label>
          <input
            id={nameId}
            type="text"
            value={name}
            onChange={(e) => setName(e.target.value)}
            className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary"
            required
          />
        </div>
        <div>
          <label htmlFor={cutoffId} className="mb-1 block text-xs font-medium text-foreground">
            Jam Cut-Off Tanggal Bisnis
          </label>
          <input
            id={cutoffId}
            type="text"
            value={businessCutoffTime}
            onChange={(e) => setBusinessCutoffTime(e.target.value)}
            placeholder="23:59:59"
            className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary"
          />
        </div>
      </div>
      <div className="flex justify-end">
        <button
          type="submit"
          disabled={isSaving}
          className="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-60"
        >
          <Save className="h-4 w-4" aria-hidden="true" />
          {isSaving ? "Menyimpan..." : "Simpan Profil"}
        </button>
      </div>
    </form>
  );
}

export function SettingsWorkspace() {
  const [feedback, setFeedback] = useState<{
    tone: "success" | "danger";
    message: string;
  } | null>(null);

  const [isAddUserOpen, setIsAddUserOpen] = useState(false);
  const [userName, setUserName] = useState("");
  const [userEmail, setUserEmail] = useState("");
  const [userPassword, setUserPassword] = useState("");
  const [userRoleCode, setUserRoleCode] = useState("kasir");
  const [isSubmittingUser, setIsSubmittingUser] = useState(false);
  const [userFormError, setUserFormError] = useState<string | null>(null);

  const userNameId = useId();
  const userEmailId = useId();
  const userPasswordId = useId();
  const userRoleId = useId();

  const settingsResource = useResource<SettingsData>(
    SETTINGS_ENDPOINT,
    (signal) => apiGet<unknown>(SETTINGS_ENDPOINT, { signal }).then(parseSettingsResponse)
  );

  function openAddUserModal() {
    setUserFormError(null);
    setUserName("");
    setUserEmail("");
    setUserPassword("");
    setUserRoleCode("kasir");
    setIsAddUserOpen(true);
  }

  async function handleAddUserSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setUserFormError(null);

    if (!userName.trim() || !userEmail.trim() || !userPassword) {
      setUserFormError("Nama, email, dan password wajib diisi.");
      return;
    }

    setIsSubmittingUser(true);
    try {
      await ensureCsrfCookie();
      await apiPost<unknown>(USERS_ENDPOINT, {
        name: userName.trim(),
        email: userEmail.trim(),
        password: userPassword,
        role_code: userRoleCode,
      });
      setIsAddUserOpen(false);
      setFeedback({ tone: "success", message: "Staf/Kasir berhasil ditambahkan." });
      await settingsResource.reload();
    } catch (error: unknown) {
      setUserFormError(apiErrorMessage(error));
    } finally {
      setIsSubmittingUser(false);
    }
  }

  const data = settingsResource.data;

  return (
    <div className="space-y-6">
      <PageHeader
        title="Pengaturan Konter"
        description="Kelola profil konter, daftar cabang, dan akses staf/kasir."
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              onClick={() => void settingsResource.reload()}
              className="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-sm font-medium text-foreground hover:bg-muted"
            >
              <RefreshCw className="h-4 w-4" aria-hidden="true" />
              Muat Ulang
            </button>
            <button
              type="button"
              onClick={openAddUserModal}
              className="inline-flex items-center gap-2 rounded-lg bg-primary px-3.5 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
            >
              <Plus className="h-4 w-4" aria-hidden="true" />
              Tambah Staf/Kasir
            </button>
          </div>
        }
      />

      {feedback !== null ? (
        <Banner tone={feedback.tone} title={feedback.tone === "success" ? "Berhasil" : "Gagal"}>
          {feedback.message}
        </Banner>
      ) : null}

      {settingsResource.phase === "loading" ? (
        <Loading variant="list" label="Memuat pengaturan konter" rows={3} />
      ) : settingsResource.phase === "error" && settingsResource.error !== null ? (
        <ErrorState
          title="Gagal memuat pengaturan konter"
          message={apiErrorMessage(settingsResource.error)}
          onRetry={() => void settingsResource.reload()}
          offline={settingsResource.error.status === 0}
        />
      ) : (
        <>
          {settingsResource.stale ? (
            <StaleBanner
              syncedAt={settingsResource.syncedAt}
              offline={settingsResource.error?.status === 0}
            />
          ) : null}

          {data === null ||
          (data.tenant === null && data.branches.length === 0 && data.users.length === 0) ? (
            <Empty
              variant="first-use"
              title="Pengaturan belum tersedia"
              description="Data profil konter dan staf tidak ditemukan."
            />
          ) : (
            <div className="space-y-6">
              {data.tenant !== null ? (
                <section className="rounded-xl border border-border bg-card p-5 shadow-xs">
                  <div className="mb-4 flex items-center gap-2">
                    <Store className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                    <h2 className="text-base font-semibold text-foreground">Profil Konter</h2>
                  </div>
                  <ProfileForm
                    key={`${data.tenant.id}-${data.tenant.name}-${data.tenant.businessCutoffTime}`}
                    tenant={data.tenant}
                    onSaved={async () => {
                      setFeedback({
                        tone: "success",
                        message: "Profil konter berhasil diperbarui.",
                      });
                      await settingsResource.reload();
                    }}
                    onError={(msg) => setFeedback({ tone: "danger", message: msg })}
                  />
                </section>
              ) : null}

              <section className="rounded-xl border border-border bg-card p-5 shadow-xs">
                <div className="mb-3 flex items-center gap-2">
                  <Building2 className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                  <h2 className="text-base font-semibold text-foreground">Cabang</h2>
                </div>
                {data.branches.length === 0 ? (
                  <p className="text-xs text-muted-foreground">Belum ada cabang terdaftar.</p>
                ) : (
                  <div className="grid gap-3 sm:grid-cols-2">
                    {data.branches.map((branch) => (
                      <div
                        key={branch.id}
                        className="rounded-lg border border-border bg-background p-3.5"
                      >
                        <p className="text-sm font-semibold text-foreground">{branch.name}</p>
                        <p className="mt-1 text-xs text-muted-foreground">
                          {branch.address ?? "Alamat belum diisi"}
                        </p>
                      </div>
                    ))}
                  </div>
                )}
              </section>

              <section className="rounded-xl border border-border bg-card p-5 shadow-xs">
                <div className="mb-3 flex items-center justify-between gap-2">
                  <div className="flex items-center gap-2">
                    <Users className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                    <h2 className="text-base font-semibold text-foreground">Daftar Staf & Kasir</h2>
                  </div>
                  <span className="text-xs text-muted-foreground">{data.users.length} pengguna</span>
                </div>
                {data.users.length === 0 ? (
                  <Empty
                    variant="first-use"
                    title="Belum ada staf"
                    description="Tambahkan akun kasir atau teknisi untuk operasional konter."
                  />
                ) : (
                  <div className="overflow-x-auto">
                    <table className="w-full min-w-[460px] text-left text-sm">
                      <thead className="border-b border-border text-xs uppercase text-muted-foreground">
                        <tr>
                          <th className="py-2.5 pr-4 font-medium">Nama</th>
                          <th className="py-2.5 px-4 font-medium">Email</th>
                          <th className="py-2.5 pl-4 font-medium">Peran</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border">
                        {data.users.map((user) => (
                          <tr key={user.id}>
                            <td className="py-2.5 pr-4 font-medium text-foreground">{user.name}</td>
                            <td className="py-2.5 px-4 text-muted-foreground">{user.email}</td>
                            <td className="py-2.5 pl-4">
                              <span className="rounded-md bg-muted px-2 py-0.5 text-xs font-medium uppercase text-foreground">
                                {user.roleCode}
                              </span>
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </section>
            </div>
          )}
        </>
      )}

      {isAddUserOpen ? (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
          role="dialog"
          aria-modal="true"
          aria-labelledby="add-user-modal-title"
        >
          <div className="w-full max-w-md rounded-xl border border-border bg-card p-5 shadow-lg">
            <div className="flex items-center justify-between gap-2 border-b border-border pb-3">
              <h2 id="add-user-modal-title" className="text-base font-semibold text-foreground">
                Tambah Staf / Kasir
              </h2>
              <button
                type="button"
                onClick={() => setIsAddUserOpen(false)}
                className="rounded-lg p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                aria-label="Tutup modal"
              >
                <X className="h-4 w-4" aria-hidden="true" />
              </button>
            </div>

            <form onSubmit={handleAddUserSubmit} className="mt-4 space-y-4">
              {userFormError !== null ? (
                <Banner tone="danger" title="Gagal">
                  {userFormError}
                </Banner>
              ) : null}

              <div>
                <label
                  htmlFor={userNameId}
                  className="mb-1 block text-xs font-medium text-foreground"
                >
                  Nama Lengkap
                </label>
                <input
                  id={userNameId}
                  type="text"
                  value={userName}
                  onChange={(e) => setUserName(e.target.value)}
                  placeholder="Nama staf"
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary"
                  required
                />
              </div>

              <div>
                <label
                  htmlFor={userEmailId}
                  className="mb-1 block text-xs font-medium text-foreground"
                >
                  Email
                </label>
                <input
                  id={userEmailId}
                  type="email"
                  value={userEmail}
                  onChange={(e) => setUserEmail(e.target.value)}
                  placeholder="kasir@konter.id"
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary"
                  required
                />
              </div>

              <div>
                <label
                  htmlFor={userPasswordId}
                  className="mb-1 block text-xs font-medium text-foreground"
                >
                  Password
                </label>
                <input
                  id={userPasswordId}
                  type="password"
                  value={userPassword}
                  onChange={(e) => setUserPassword(e.target.value)}
                  minLength={12}
                  placeholder="Minimal 12 karakter"
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary"
                  required
                />
              </div>

              <div>
                <label
                  htmlFor={userRoleId}
                  className="mb-1 block text-xs font-medium text-foreground"
                >
                  Peran (Role)
                </label>
                <select
                  id={userRoleId}
                  value={userRoleCode}
                  onChange={(e) => setUserRoleCode(e.target.value)}
                  className="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary"
                >
                  <option value="kasir">Kasir</option>
                  <option value="manager">Manager</option>
                  <option value="staff">Staff</option>
                </select>
              </div>

              <div className="flex items-center justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setIsAddUserOpen(false)}
                  className="rounded-lg border border-border px-3.5 py-2 text-sm font-medium text-foreground hover:bg-muted"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={isSubmittingUser}
                  className="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-60"
                >
                  {isSubmittingUser ? "Menyimpan..." : "Simpan Staf"}
                </button>
              </div>
            </form>
          </div>
        </div>
      ) : null}
    </div>
  );
}
