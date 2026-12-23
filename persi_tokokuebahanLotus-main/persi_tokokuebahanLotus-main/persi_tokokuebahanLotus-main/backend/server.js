// Server sederhana tanpa dependensi: menyajikan frontend dan menyimpan data ke file JSON.
const http = require("http");
const fs = require("fs");
const path = require("path");
const crypto = require("crypto");

const PORT = process.env.PORT || 3000;
const FRONTEND = path.join(__dirname, "..", "frontend");
const DB = path.join(__dirname, "..", "database");
const COLLECTIONS = ["products", "batches", "stockLog", "expenses", "returns", "salesLog", "repackTransactions"];
const MIME = { ".html": "text/html; charset=utf-8", ".css": "text/css; charset=utf-8", ".js": "text/javascript; charset=utf-8", ".json": "application/json", ".png": "image/png", ".svg": "image/svg+xml", ".ico": "image/x-icon" };
const sessions = new Map();

const read = n => JSON.parse(fs.readFileSync(path.join(DB, n + ".json"), "utf8"));
const write = (n, v) => fs.writeFileSync(path.join(DB, n + ".json"), JSON.stringify(v, null, 2) + "\n");
const readUsers = () => JSON.parse(fs.readFileSync(path.join(DB, "users.json"), "utf8"));
const getCookie = (req, name) => {
  const cookie=(req.headers.cookie||"").split(";").map(v=>v.trim()).find(v=>v.startsWith(name+"="));
  return cookie ? decodeURIComponent(cookie.slice(name.length+1)) : "";
};
const getSession = req => sessions.get(getCookie(req, "lotus_session"));
const publicUser = user => ({ id:user.id, name:user.name, initials:user.initials, role:user.role, username:user.username });
const sessionCookie = token => `lotus_session=${encodeURIComponent(token)}; Path=/; HttpOnly; SameSite=Lax`;

// Menghasilkan deklarasi data yang dipakai app.js
function dataScript() {
  const j = v => JSON.stringify(v, null, 2);
  const s = read("state");
  return `const products = ${j(read("products"))};
let stockLog = ${j(read("stockLog"))};
let batches = ${j(read("batches"))};
let expenses = ${j(read("expenses"))};
let nextExpenseId = ${s.nextExpenseId};
let returns = ${j(read("returns"))};
let salesLog = ${j(read("salesLog"))};
let repackTransactions = ${j(read("repackTransactions"))};
let salesDate = ${JSON.stringify(s.salesDate || "2026-12-02")};
let salesToday = ${s.salesToday}, txToday = ${s.txToday}, nextTrx = ${s.nextTrx}, recentActs = ${j(s.recentActs)};
`;
}

http.createServer((req, res) => {
  const url = req.url.split("?")[0];
  if (req.method === "POST" && url === "/api/login") {
    let body = "";
    req.on("data", c => { body += c; if (body.length > 1024 * 1024) req.destroy(); });
    req.on("end", () => {
      try {
        const credentials=JSON.parse(body);
        const username=String(credentials.username||"").trim().toLowerCase();
        const password=String(credentials.password||"");
        const user=readUsers().find(u=>u.username.toLowerCase()===username&&u.password===password);
        if(!user){
          res.writeHead(401,{"Content-Type":"application/json"});
          return res.end(JSON.stringify({ok:false,message:"Nama pengguna atau kata sandi tidak sesuai."}));
        }
        const token=crypto.randomBytes(24).toString("hex");
        sessions.set(token,{user:publicUser(user)});
        res.writeHead(200,{"Content-Type":"application/json","Set-Cookie":sessionCookie(token)});
        res.end(JSON.stringify({ok:true,user:publicUser(user)}));
      } catch {
        res.writeHead(400,{"Content-Type":"application/json"});
        res.end(JSON.stringify({ok:false,message:"Permintaan login tidak valid."}));
      }
    });
    return;
  }
  if (req.method === "GET" && url === "/api/session") {
    const session=getSession(req);
    if(!session){
      res.writeHead(401,{"Content-Type":"application/json"});
      return res.end(JSON.stringify({ok:false}));
    }
    res.writeHead(200,{"Content-Type":"application/json","Cache-Control":"no-store"});
    return res.end(JSON.stringify(session.user));
  }
  if (req.method === "POST" && url === "/api/logout") {
    const token=getCookie(req,"lotus_session");
    sessions.delete(token);
    res.writeHead(200,{"Content-Type":"application/json","Set-Cookie":"lotus_session=; Path=/; HttpOnly; SameSite=Lax; Max-Age=0"});
    return res.end(JSON.stringify({ok:true}));
  }
  if (req.method === "GET" && url === "/api/data.js") {
    res.writeHead(200, { "Content-Type": MIME[".js"], "Cache-Control": "no-store" });
    return res.end(dataScript());
  }
  if (req.method === "POST" && url === "/api/save") {
    let body = "";
    req.on("data", c => { body += c; if (body.length > 5e6) req.destroy(); });
    req.on("end", () => {
      try {
        const d = JSON.parse(body);
        COLLECTIONS.forEach(n => Array.isArray(d[n]) && write(n, d[n]));
        if (d.state && typeof d.state === "object") write("state", d.state);
        res.writeHead(200, { "Content-Type": "application/json" });
        res.end('{"ok":true}');
      } catch {
        res.writeHead(400); res.end('{"ok":false}');
      }
    });
    return;
  }
  const file = path.normalize(path.join(FRONTEND, url === "/" ? "index.html" : url));
  if (!file.startsWith(FRONTEND) || !fs.existsSync(file) || fs.statSync(file).isDirectory()) {
    res.writeHead(404); return res.end("Not found");
  }
  res.writeHead(200, { "Content-Type": MIME[path.extname(file)] || "application/octet-stream" });
  fs.createReadStream(file).pipe(res);
}).listen(PORT, () => console.log(`Lotus berjalan di http://localhost:${PORT}`));
