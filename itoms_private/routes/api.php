<?php
// JSON API. Session-authenticated except the monitoring ingest which uses a per-service bearer token.
return [
  ['POST','/api/sync','SyncController@push',null],
  ['GET','/api/sync/bootstrap','SyncController@bootstrap',null],
  ['GET','/api/session','SyncController@session',null],
  ['POST','/api/monitoring/ingest','MonitoringController@ingest','token'],
];
