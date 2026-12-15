import { FileUploadForm } from "./components/FileUploadForm";
import "./App.css";

function App() {
  return (
    <>
      <section id="center">
        <div>
          <h1>Upload Enrollment CSV File</h1>
        </div>
        <FileUploadForm />
      </section>
    </>
  );
}

export default App;
