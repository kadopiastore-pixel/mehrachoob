' Starts run.cmd without a console window and waits for it, so Task Scheduler
' sees the job as running (needed for "do not start a second instance").
Dim sh, fso, args, i
Set sh = CreateObject("WScript.Shell")
Set fso = CreateObject("Scripting.FileSystemObject")
args = ""
For i = 0 To WScript.Arguments.Count - 1
  args = args & " " & WScript.Arguments(i)
Next
WScript.Quit sh.Run("""" & fso.GetParentFolderName(WScript.ScriptFullName) & "\run.cmd""" & args, 0, True)
