import { presign } from "../functions/room/core.ts";
const u = await presign({ method: "GET", endpoint: "https://s3.amazonaws.com", bucket: "examplebucket", key: "test.txt", pathStyle: false,
  accessKey: "AKIAIOSFODNN7EXAMPLE", secretKey: "wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY", region: "us-east-1",
  date: new Date("2013-05-24T00:00:00Z"), expires: 86400 });
const want = "aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404";
console.log(u.endsWith(want) ? "SIGV4 OK" : "SIGV4 MISMATCH " + u); if (!u.endsWith(want)) process.exit(1);
