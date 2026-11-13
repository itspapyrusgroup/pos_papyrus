using System.Diagnostics;
using System.Net;
using System.Text.Json;

const string prefix = "http://127.0.0.1:18765/";
using var listener = new HttpListener();
listener.Prefixes.Add(prefix);
try
{
    listener.Start();
}
catch (HttpListenerException ex)
{
    Console.Error.WriteLine($"Tidak bisa membuka {prefix}: {ex.Message}");
    Console.Error.WriteLine("Pastikan tidak ada NxTetherBridge lain yang sedang berjalan.");
    return 1;
}

Console.WriteLine("NX Tether Bridge aktif di http://127.0.0.1:18765/status");
Console.WriteLine("Biarkan jendela ini tetap terbuka saat halaman Studio digunakan.");

while (listener.IsListening)
{
    HttpListenerContext context;
    try { context = await listener.GetContextAsync(); }
    catch (HttpListenerException) { break; }

    var response = context.Response;
    response.Headers["Access-Control-Allow-Origin"] = "*";
    response.Headers["Access-Control-Allow-Methods"] = "GET, OPTIONS";
    response.Headers["Access-Control-Allow-Headers"] = "Content-Type";
    response.Headers["Cache-Control"] = "no-store";

    if (context.Request.HttpMethod == "OPTIONS")
    {
        response.StatusCode = 204;
        response.Close();
        continue;
    }

    if (context.Request.HttpMethod != "GET" || context.Request.Url?.AbsolutePath != "/status")
    {
        response.StatusCode = 404;
        response.Close();
        continue;
    }

    var running = Process.GetProcesses().Any(p =>
    {
        try
        {
            var name = p.ProcessName.Replace(" ", "", StringComparison.Ordinal).ToLowerInvariant();
            return name is "nxtether" or "nxtether.exe";
        }
        catch { return false; }
        finally { p.Dispose(); }
    });
    var payload = JsonSerializer.Serialize(new { ok = true, nxTetherRunning = running });
    var bytes = System.Text.Encoding.UTF8.GetBytes(payload);
    response.ContentType = "application/json; charset=utf-8";
    response.ContentLength64 = bytes.Length;
    await response.OutputStream.WriteAsync(bytes);
    response.Close();
}

return 0;
