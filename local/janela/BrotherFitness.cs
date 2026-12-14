// Brother Fitness - janela do sistema da recepção.
// Programa pequeno que mostra o painel local (http://localhost:8080) numa janela própria, com o ícone da academia
// em alta resolução. Usa o motor do Edge que já vem no Windows (WebView2). Compilado no próprio PC pelo instalador
// com o compilador C# do .NET Framework (C# 5): por isso não usa recursos de versões mais novas da linguagem.
using System;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Runtime.InteropServices;
using System.Threading;
using System.Windows.Forms;
using Microsoft.Web.WebView2.Core;
using Microsoft.Web.WebView2.WinForms;

static class Programa
{
    public const string Endereco = "http://localhost:8080/login.php";
    public const string Titulo = "Brother Fitness";

    [DllImport("user32.dll")] static extern bool SetProcessDPIAware();
    [DllImport("shcore.dll")] static extern int SetProcessDpiAwareness(int valor);
    [DllImport("shell32.dll", CharSet = CharSet.Unicode)] static extern int SetCurrentProcessExplicitAppUserModelID(string id);
    [DllImport("user32.dll", CharSet = CharSet.Unicode)] static extern IntPtr FindWindow(string classe, string titulo);
    [DllImport("user32.dll")] static extern bool SetForegroundWindow(IntPtr janela);
    [DllImport("user32.dll")] static extern bool ShowWindow(IntPtr janela, int modo);
    [DllImport("user32.dll")] static extern bool IsIconic(IntPtr janela);

    [STAThread]
    static void Main()
    {
        // Nitidez em telas com escala (125%, 150%...): sem isso o Windows estica a janela e o ícone.
        try { SetProcessDpiAwareness(2); } catch { try { SetProcessDPIAware(); } catch { } }
        try { SetCurrentProcessExplicitAppUserModelID("BrotherFitness.Recepcao"); } catch { }

        bool primeira;
        using (var trava = new Mutex(true, "BrotherFitness.Recepcao.Janela", out primeira))
        {
            if (!primeira)
            {
                // Já está aberto: traz a janela para a frente em vez de abrir outra.
                IntPtr j = FindWindow(null, Titulo);
                if (j != IntPtr.Zero) { if (IsIconic(j)) ShowWindow(j, 9); SetForegroundWindow(j); }
                return;
            }
            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            Application.Run(new Janela());
        }
    }
}

class Janela : Form
{
    [DllImport("user32.dll")] static extern IntPtr SendMessage(IntPtr janela, int msg, IntPtr w, IntPtr l);
    [DllImport("user32.dll")] static extern int GetSystemMetrics(int indice);

    readonly WebView2 web = new WebView2();
    readonly System.Windows.Forms.Timer tentarDeNovo = new System.Windows.Forms.Timer();
    readonly string pasta = Path.GetDirectoryName(Application.ExecutablePath);
    Icon iconeGrande, iconePequeno;

    public Janela()
    {
        Text = Programa.Titulo;
        BackColor = Color.FromArgb(10, 12, 15);
        MinimumSize = new Size(900, 600);
        StartPosition = FormStartPosition.CenterScreen;
        Size = new Size(1280, 820);
        WindowState = FormWindowState.Maximized;
        KeyPreview = true;
        // Sempre abre ocupando a tela toda (maximizado), mesmo que o Windows peça outro tamanho.
        Shown += delegate { WindowState = FormWindowState.Maximized; Activate(); };

        string ico = Path.Combine(pasta, "app.ico");
        if (File.Exists(ico)) { try { Icon = new Icon(ico); } catch { } }

        web.Dock = DockStyle.Fill;
        web.DefaultBackgroundColor = BackColor;
        Controls.Add(web);

        tentarDeNovo.Interval = 3000;
        tentarDeNovo.Tick += delegate { tentarDeNovo.Stop(); if (web.CoreWebView2 != null) web.CoreWebView2.Navigate(Programa.Endereco); };

        KeyDown += delegate (object s, KeyEventArgs e)
        {
            if (e.KeyCode == Keys.F5 && web.CoreWebView2 != null) web.CoreWebView2.Reload();
            if (e.KeyCode == Keys.F11) AlternarTelaCheia();
        };
        Load += async delegate
        {
            try
            {
                string dados = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "BrotherFitness", "Janela");
                var ambiente = await CoreWebView2Environment.CreateAsync(null, dados);
                await web.EnsureCoreWebView2Async(ambiente);
            }
            catch (Exception)
            {
                // Sem o motor do Edge (WebView2): abre no navegador padrão do PC.
                try { Process.Start(Programa.Endereco); } catch { }
                Close();
                return;
            }
            var core = web.CoreWebView2;
            core.Settings.IsStatusBarEnabled = false;
            core.Settings.AreDevToolsEnabled = false;
            core.Settings.IsZoomControlEnabled = true;
            // Links para fora do painel (WhatsApp, site, Instagram...) abrem no navegador.
            core.NewWindowRequested += delegate (object s, CoreWebView2NewWindowRequestedEventArgs e)
            {
                e.Handled = true;
                AbrirFora(e.Uri);
            };
            core.NavigationStarting += delegate (object s, CoreWebView2NavigationStartingEventArgs e)
            {
                if (!DoPainel(e.Uri)) { e.Cancel = true; AbrirFora(e.Uri); }
            };
            core.NavigationCompleted += delegate (object s, CoreWebView2NavigationCompletedEventArgs e)
            {
                // Painel ainda iniciando (logo depois de ligar o PC): mostra aviso e tenta de novo sozinho.
                if (!e.IsSuccess && e.WebErrorStatus != CoreWebView2WebErrorStatus.OperationCanceled)
                {
                    core.NavigateToString(PaginaAguarde());
                    tentarDeNovo.Start();
                }
            };
            core.Navigate(Programa.Endereco);
        };
    }

    protected override void OnHandleCreated(EventArgs e)
    {
        base.OnHandleCreated(e);
        // Ícone no tamanho exato da tela (barra de tarefas e Alt+Tab), a partir do .ico de alta resolução.
        string ico = Path.Combine(pasta, "app.ico");
        if (!File.Exists(ico)) return;
        try
        {
            int g = GetSystemMetrics(11), p = GetSystemMetrics(49);   // SM_CXICON, SM_CXSMICON
            iconeGrande = new Icon(ico, g, g);
            iconePequeno = new Icon(ico, p, p);
            SendMessage(Handle, 0x80, (IntPtr)1, iconeGrande.Handle);   // WM_SETICON, ICON_BIG
            SendMessage(Handle, 0x80, (IntPtr)0, iconePequeno.Handle);  // WM_SETICON, ICON_SMALL
        }
        catch { }
    }

    static bool DoPainel(string uri)
    {
        return uri.StartsWith("http://localhost:8080", StringComparison.OrdinalIgnoreCase)
            || uri.StartsWith("http://127.0.0.1:8080", StringComparison.OrdinalIgnoreCase)
            || uri.StartsWith("data:", StringComparison.OrdinalIgnoreCase)
            || uri.StartsWith("about:", StringComparison.OrdinalIgnoreCase);
    }

    static void AbrirFora(string uri)
    {
        if (uri.StartsWith("http://", StringComparison.OrdinalIgnoreCase) || uri.StartsWith("https://", StringComparison.OrdinalIgnoreCase)
            || uri.StartsWith("mailto:", StringComparison.OrdinalIgnoreCase) || uri.StartsWith("tel:", StringComparison.OrdinalIgnoreCase))
        {
            try { Process.Start(uri); } catch { }
        }
    }

    FormWindowState estadoAntes = FormWindowState.Maximized;
    void AlternarTelaCheia()
    {
        if (FormBorderStyle == FormBorderStyle.None)
        {
            FormBorderStyle = FormBorderStyle.Sizable;
            WindowState = estadoAntes;
        }
        else
        {
            estadoAntes = WindowState;
            FormBorderStyle = FormBorderStyle.None;
            WindowState = FormWindowState.Normal;
            WindowState = FormWindowState.Maximized;
        }
    }

    static string PaginaAguarde()
    {
        return "<!doctype html><meta charset='utf-8'><body style='margin:0;height:100vh;display:flex;align-items:center;justify-content:center;"
             + "background:#0a0c0f;color:#e8edf3;font-family:Segoe UI,system-ui,sans-serif;text-align:center'>"
             + "<div><div style='font-size:22px;font-weight:600'>Iniciando o sistema da recepção…</div>"
             + "<div style='margin-top:10px;color:#8a96a8'>Isso leva alguns segundos depois de ligar o computador.</div></div></body>";
    }
}
