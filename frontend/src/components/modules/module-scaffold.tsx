"use client";

import { Inbox } from "lucide-react";

import { apiGet, apiErrorMessage } from "@/lib/api";
import { extractRecords } from "@/lib/response";
import { useResource } from "@/lib/use-resource";

import { Empty } from "@/components/states/empty";
import { Error as ErrorState } from "@/components/states/error";
import { Loading, type LoadingVariant } from "@/components/states/loading";
import { StaleBanner } from "@/components/states/stale-banner";
import { PageHeader } from "@/components/shell/page-header";

function isPrimitive(value: unknown): value is string | number | boolean {
  return typeof value === "string" || typeof value === "number" || typeof value === "boolean";
}

export interface ModuleScaffoldProps {
  title: string;
  description: string;
  endpoint: string;
  capabilities: readonly string[];
  emptyTitle: string;
  emptyDescription: string;
  loadingVariant?: LoadingVariant;
  blockedAction?: string;
}

/**
 * Kerangka modul: judul dan state sudah benar, isi menunggu kontrak endpoint.
 * Data yang tampil adalah apa pun yang benar-benar dikembalikan endpoint, bukan
 * contoh buatan.
 */
export function ModuleScaffold({
  title,
  description,
  endpoint,
  capabilities,
  emptyTitle,
  emptyDescription,
  loadingVariant = "table",
  blockedAction,
}: ModuleScaffoldProps) {
  const resource = useResource<unknown>(endpoint, (signal) => apiGet<unknown>(endpoint, { signal }));
  const records = resource.data === null ? [] : extractRecords(resource.data);

  return (
    <div className="min-w-0">
      <PageHeader title={title} description={description} />

      <section aria-labelledby="lingkup-modul" className="mb-6">
        <h2 id="lingkup-modul" className="mb-3 text-xl font-semibold text-primary">
          Lingkup modul
        </h2>
        <ul className="card grid list-inside list-disc gap-2 p-4 text-sm text-secondary sm:grid-cols-2">
          {capabilities.map((capability) => (
            <li key={capability}>{capability}</li>
          ))}
        </ul>
      </section>

      <section aria-labelledby="data-modul">
        <h2 id="data-modul" className="mb-3 break-words text-xl font-semibold text-primary">
          Data dari {endpoint}
        </h2>

        {resource.phase === "loading" && resource.data === null ? (
          <Loading variant={loadingVariant} rows={4} label={`Memuat ${title}`} />
        ) : null}

        {resource.phase === "error" && resource.error !== null ? (
          <ErrorState
            title={`Tidak bisa memuat ${title.toLowerCase()}`}
            message={apiErrorMessage(resource.error)}
            onRetry={resource.reload}
            offline={resource.error.status === 0}
          />
        ) : null}

        {resource.data !== null ? (
          <div className="flex flex-col gap-4">
            {resource.stale && resource.error !== null ? (
              <StaleBanner
                syncedAt={resource.syncedAt}
                offline={resource.error.status === 0}
                blockedAction={blockedAction}
              />
            ) : null}
            {records.length === 0 ? (
              <Empty
                variant="first-use"
                icon={Inbox}
                title={emptyTitle}
                description={emptyDescription}
              />
            ) : (
              <ul className="card divide-y divide-line-subtle">
                {records.slice(0, 20).map((record, index) => (
                  <li key={typeof record.id === "string" ? record.id : index} className="flex flex-wrap gap-x-6 gap-y-1 p-3 text-sm">
                    {Object.entries(record)
                      .filter(([, value]) => isPrimitive(value))
                      .slice(0, 6)
                      .map(([key, value]) => (
                        <span key={key} className="text-secondary">
                          <span className="text-2xs uppercase tracking-[0.04em] text-muted-foreground">{key}</span>{" "}
                          <span className="tabular text-primary">{String(value)}</span>
                        </span>
                      ))}
                  </li>
                ))}
              </ul>
            )}
          </div>
        ) : null}
      </section>
    </div>
  );
}
