#include <iostream>
#include <iterator>
#include <memory>
#include <string>
#include <vector>

#include "translator/parser.h"
#include "translator/response.h"
#include "translator/response_options.h"
#include "translator/service.h"

// Reads records from stdin, each one a kind byte ('T' text, 'H' HTML) followed by the
// text and a NUL byte, translates them in one batch, and writes the translations to
// stdout, each one followed by a NUL byte, in the same order.
int main(int argc, char *argv[]) {
  using namespace marian::bergamot;
  ConfigParser<BlockingService> configParser("foehn-bergamot", /*multiOpMode=*/false);
  configParser.parseArgs(argc, argv);
  auto &config = configParser.getConfig();

  BlockingService service(config.serviceConfig);
  auto options = parseOptionsFromFilePath(config.modelConfigPaths.front());
  auto model = std::make_shared<TranslationModel>(options);

  std::string input((std::istreambuf_iterator<char>(std::cin)), std::istreambuf_iterator<char>());
  std::vector<std::string> texts;
  std::vector<ResponseOptions> responseOptions;
  size_t start = 0;
  while (start < input.size()) {
    size_t end = input.find('\0', start);
    if (end == std::string::npos) end = input.size();
    if (end > start) {
      ResponseOptions o;
      o.HTML = input[start] == 'H';
      o.alignment = o.HTML;
      texts.emplace_back(input.substr(start + 1, end - start - 1));
      responseOptions.push_back(o);
    }
    start = end + 1;
  }

  auto responses = service.translateMultiple(model, std::move(texts), responseOptions);
  for (auto &response : responses) {
    std::cout << response.target.text;
    std::cout.put('\0');
  }
  return 0;
}
