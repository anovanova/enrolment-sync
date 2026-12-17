export type ImportStatus =
  | "create"
  | "update"
  | "unchanged"
  | "skip"
  | "conflict";

export interface ImportRow {
  id: number;
  row_number: number;
  email: string | null;
  course_code: string | null;
  first_name: string | null;
  last_name: string | null;
  role: string | null;
  status: ImportStatus;
  reason_code: string | null;
  changes: Record<
    string,
    {
      old: string | null;
      new: string | null;
    }
  >;
}

export interface ImportSummary {
  total: number;
  create: number;
  update: number;
  unchanged: number;
  skip: number;
  conflict: number;
}

export interface Pagination {
  page: number;
  limit: number;
  total: number;
  total_pages: number;
}

export type StatusFilter = ImportStatus | "all";

export interface FieldChange {
  old: string | null;
  new: string | null;
}

export interface PreviewRow {
  row_number: number;
  email: string | null;
  course_code: string | null;
  first_name: string | null;
  last_name: string | null;
  role: string | null;
  status: ImportStatus;
  reason_code: string;
  changes: Record<string, FieldChange> | null;
}

export interface Summary {
  total: number;
  create: number;
  update: number;
  unchanged: number;
  skip: number;
  conflict: number;
}

export interface PreviewStart {
  import_id: string;
  filename: string;
  summary: Summary;
}

export interface PreviewPage {
  page: number;
  limit: number;
  total: number;
  rows: PreviewRow[];
}
