import { useEffect, useState } from "react";
import { downloadRejects, getPreviewPage, uploadCsv, applyImport } from "./api";

import type {
  PreviewPage,
  PreviewStart,
  PreviewRow,
  StatusFilter,
  ImportStatus,
} from "./types";

const filters: StatusFilter[] = [
  "all",
  "create",
  "update",
  "unchanged",
  "skip",
  "conflict",
];

export default function App() {
  const [file, setFile] = useState<File | null>(null);

  const [preview, setPreview] = useState<PreviewStart | null>(null);
  const [pageData, setPageData] = useState<PreviewPage | null>(null);

  const [page, setPage] = useState(1);
  const [filter, setFilter] = useState<StatusFilter>("all");

  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const [applying, setApplying] = useState(false);
  const [applyResult, setApplyResult] = useState<any>(null);

  // Upload CSV and generate preview.
  async function startPreview() {
    if (!file) return;

    setBusy(true);
    setError("");

    setPreview(null);
    setPageData(null);

    try {
      const data = await uploadCsv(file);

      setPreview(data);
      setPage(1);
      setFilter("all");
    } catch (e) {
      setError(e instanceof Error ? e.message : "Failed to generate preview");
    } finally {
      setBusy(false);
    }
  }

  // Retrieve paginated preview rows.
  useEffect(() => {
    if (!preview) return;

    let cancelled = false;

    async function loadPreview() {
      setBusy(true);
      setError("");

      try {
        const data = await getPreviewPage(preview!.import_id, page, filter);

        if (!cancelled) {
          setPageData(data);
        }
      } catch (e) {
        if (!cancelled) {
          setError(
            e instanceof Error ? e.message : "Failed to load preview rows",
          );
        }
      } finally {
        if (!cancelled) {
          setBusy(false);
        }
      }
    }

    loadPreview();

    return () => {
      cancelled = true;
    };
  }, [preview, page, filter]);

  // Calculate page count.
  const pageCount = pageData
    ? Math.max(1, Math.ceil(pageData.total / pageData.limit))
    : 1;

  // Change filter.
  function handleFilterChange(value: StatusFilter) {
    setFilter(value);
    setPage(1);
    setPageData(null);
  }

  // Change selected file.
  function handleFileChange(file: File | null) {
    setFile(file);
    setPreview(null);
    setPageData(null);
    setPage(1);
    setFilter("all");
    setError("");
  }

  // Download rejected CSV rows.
  async function handleDownloadRejects() {
    if (!preview) return;

    try {
      await downloadRejects(preview.import_id);
    } catch (e) {
      setError(
        e instanceof Error ? e.message : "Failed to download rejected rows",
      );
    }
  }

  async function handleApplyImport() {
    if (!preview) return;

    const confirmed = window.confirm(
      "Are you sure you want to apply this import? " +
        "This will create or update enrolment records.",
    );

    if (!confirmed) return;

    try {
      setApplying(true);
      setError("");

      const result = await applyImport(preview.import_id);

      setApplyResult(result);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Failed to apply import.");
    } finally {
      setApplying(false);
    }
  }

  return (
    <main className="container">
      <header>
        <h1>Enrolment Import</h1>

        <p>
          Upload a CSV, inspect every classification, and download rejected rows
          before applying.
        </p>
      </header>

      {/* Upload section */}
      <section className="panel upload">
        <label htmlFor="csv">CSV file</label>

        <input
          id="csv"
          type="file"
          accept=".csv,text/csv"
          onChange={(e) => {
            handleFileChange(e.target.files?.[0] ?? null);
          }}
        />

        {file && (
          <span className="filename">
            {file.name} · {(file.size / 1024 / 1024).toFixed(2)} MB
          </span>
        )}

        <button disabled={!file || busy} onClick={startPreview}>
          {busy && !preview ? "Processing CSV…" : "Generate Preview"}
        </button>
      </section>

      {/* Error message */}
      {error && <div className="error">{error}</div>}

      {preview && (
        <>
          {/* Summary */}
          <section className="summary-grid">
            {(
              [
                "create",
                "update",
                "unchanged",
                "skip",
                "conflict",
              ] as ImportStatus[]
            ).map((status) => (
              <div className={`summary-card ${status}`} key={status}>
                <span>{status.toUpperCase()}</span>

                <strong>{preview.summary[status].toLocaleString()}</strong>
              </div>
            ))}

            <div className="summary-card total">
              <span>TOTAL</span>

              <strong>{preview.summary.total.toLocaleString()}</strong>
            </div>
          </section>

          {/* Preview table */}
          <section className="panel">
            <div className="toolbar">
              <div className="filters">
                {filters.map((value) => (
                  <button
                    key={value}
                    className={filter === value ? "selected" : ""}
                    disabled={busy}
                    onClick={() => handleFilterChange(value)}
                  >
                    {value.toUpperCase()}
                  </button>
                ))}
              </div>

              <button className="secondary" onClick={handleDownloadRejects}>
                Download rejects.csv
              </button>
            </div>

            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>CSV Row</th>
                    <th>Email</th>
                    <th>Course</th>
                    <th>Name</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Reason</th>
                    <th>Diff</th>
                  </tr>
                </thead>

                <tbody>
                  {pageData?.rows.map((row: PreviewRow) => (
                    <tr key={row.row_number}>
                      <td>{row.row_number}</td>

                      <td>{row.email ?? "—"}</td>

                      <td>{row.course_code ?? "—"}</td>

                      <td>
                        {[row.first_name, row.last_name]
                          .filter(Boolean)
                          .join(" ") || "—"}
                      </td>

                      <td>{row.role ?? "—"}</td>

                      <td>
                        <span className={`badge ${row.status}`}>
                          {row.status.toUpperCase()}
                        </span>
                      </td>

                      <td>
                        {row.reason_code ? <code>{row.reason_code}</code> : "—"}
                      </td>

                      <td className="diff">
                        {row.changes && Object.keys(row.changes).length > 0
                          ? Object.entries(row.changes).map(
                              ([field, change]) => (
                                <div key={field}>
                                  <b>{field}</b>:{" "}
                                  <span className="old">
                                    {change.old ?? "—"}
                                  </span>
                                  {" → "}
                                  <span className="new">
                                    {change.new ?? "—"}
                                  </span>
                                </div>
                              ),
                            )
                          : "—"}
                      </td>
                    </tr>
                  ))}

                  {pageData && pageData.rows.length === 0 && (
                    <tr>
                      <td colSpan={8} className="empty">
                        No rows for this filter.
                      </td>
                    </tr>
                  )}

                  {!pageData && busy && (
                    <tr>
                      <td colSpan={8} className="empty">
                        Loading preview rows...
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>

            {/* Pagination */}
            <footer className="pagination">
              <span>
                {pageData
                  ? `Showing ${
                      pageData.total === 0 ? 0 : (page - 1) * pageData.limit + 1
                    }–${Math.min(
                      page * pageData.limit,
                      pageData.total,
                    )} of ${pageData.total.toLocaleString()}`
                  : "Loading rows..."}

                {busy && preview ? " · Loading..." : ""}
              </span>

              <div>
                <button
                  className="secondary"
                  disabled={page <= 1 || busy}
                  onClick={() => setPage((p) => p - 1)}
                >
                  Previous
                </button>

                <span>
                  Page {page} / {pageCount}
                </span>

                <button
                  className="secondary"
                  disabled={page >= pageCount || busy}
                  onClick={() => setPage((p) => p + 1)}
                >
                  Next
                </button>
              </div>
            </footer>
          </section>

          <button
            type="button"
            onClick={handleApplyImport}
            disabled={applying || !preview || !!applyResult}
          >
            {applying ? "Applying..." : "Apply Import"}
          </button>

          {applyResult && (
            <div>
              <h3>Import Applied Successfully</h3>

              <p>Created: {applyResult.summary.created}</p>
              <p>Updated: {applyResult.summary.updated}</p>
              <p>Unchanged: {applyResult.summary.unchanged}</p>
              <p>Skipped: {applyResult.summary.skipped}</p>
              <p>Conflicts: {applyResult.summary.conflicts}</p>
            </div>
          )}
        </>
      )}
    </main>
  );
}
