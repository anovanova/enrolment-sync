const API_URL = "http://localhost:8000";

export async function uploadCsv(file: File) {
  const formData = new FormData();
  formData.append("file", file);

  const response = await fetch(`${API_URL}/upload`, {
    method: "POST",
    body: formData,
  });

  const result = await response.json();

  if (!response.ok) {
    throw new Error(result.message || "Upload failed");
  }

  return result;
}

export async function getPreviewPage(
  importId: string,
  page = 1,
  status = "all",
) {
  const params = new URLSearchParams({
    page: String(page),
    limit: "50",
    status,
  });

  const response = await fetch(
    `${API_URL}/imports/${importId}/preview?${params}`,
  );

  const result = await response.json();

  if (!response.ok) {
    throw new Error(result.message || "Failed to retrieve preview");
  }

  return {
    rows: result.data.data,
    page: result.data.pagination.page,
    limit: result.data.pagination.limit,
    total: result.data.pagination.total,
  };
}

export async function getSummary(importId: number) {
  const response = await fetch(`${API_URL}/imports/${importId}/summary`);

  const result = await response.json();

  if (!response.ok) {
    throw new Error(result.message || "Failed to retrieve summary");
  }

  return result.data;
}

export async function downloadRejects(importId: number) {
  const response = await fetch(`${API_URL}/imports/${importId}/rejects`);

  if (!response.ok) {
    const result = await response.json();

    throw new Error(result.message || "Failed to download rejects.");
  }

  const blob = await response.blob();

  const url = window.URL.createObjectURL(blob);

  const link = document.createElement("a");

  link.href = url;
  link.download = "rejects.csv";

  document.body.appendChild(link);

  link.click();

  link.remove();

  window.URL.revokeObjectURL(url);
}

export async function applyImport(importId: number) {
  const response = await fetch(`${API_URL}/imports/${importId}/apply`, {
    method: "POST",
  });

  const result = await response.json();

  if (!response.ok) {
    throw new Error(result.message || "Failed to apply import.");
  }

  return result.data;
}
