export type StorageTargetProvider = 's3' | 'minio';
export type DatabaseConnectionDriver = 'postgres' | 'mysql';

export interface StorageTarget {
  id: number;
  name: string;
  provider: StorageTargetProvider;
  bucket: string;
  region: string;
  endpoint: string | null;
  prefix: string | null;
  is_default: boolean;
  has_access_key: boolean;
  has_secret_key: boolean;
  created_at: string;
  updated_at: string;
}

export interface DatabaseConnectionItem {
  id: number;
  name: string;
  driver: DatabaseConnectionDriver;
  host: string;
  port: number;
  database: string;
  username: string;
  ssl_mode: string | null;
  has_password: boolean;
  created_at: string;
  updated_at: string;
}

export interface StorageTargetPayload {
  name: string;
  provider: StorageTargetProvider;
  bucket: string;
  region: string;
  endpoint: string | null;
  access_key?: string;
  secret_key?: string;
  prefix: string | null;
  is_default: boolean;
}

export interface DatabaseConnectionPayload {
  name: string;
  driver: DatabaseConnectionDriver;
  host: string;
  port: number;
  database: string;
  username: string;
  password?: string;
  ssl_mode: string | null;
}

export interface ConnectionTestResult {
  message: string;
}
